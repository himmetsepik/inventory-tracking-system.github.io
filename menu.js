(() => {
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];
  const defaults = {
    products: [
      {id:1, code:"KAM-001", name:"IP Kamera 4MP", category:"Kamera", unit:"adet", min:5, qty:12, warehouse:"Ana Depo"},
      {id:2, code:"KAY-002", name:"NVR Kayıt Cihazı", category:"Kayıt Cihazı", unit:"adet", min:3, qty:2, warehouse:"Ana Depo"},
      {id:3, code:"KAB-003", name:"Cat6 Kablo", category:"Kablo", unit:"m", min:100, qty:450, warehouse:"Şube Deposu"},
      {id:4, code:"ADA-004", name:"Adaptör 12V", category:"Aksesuar", unit:"adet", min:10, qty:24, warehouse:"Ana Depo"}
    ],
    users: [{name:"Demo Kullanıcı",email:"demo@example.com",role:"Yönetici"}],
    movements: [{date:new Date().toISOString().slice(0,10),kind:"Giriş",product:"IP Kamera 4MP",source:"—",target:"Ana Depo",qty:"12 adet",user:"Demo Kullanıcı",note:"Başlangıç örnek verisi"}],
    audit: []
  };
  let data;
  try { data = JSON.parse(localStorage.getItem("kamera-stok-demo") || "null") || structuredClone(defaults); }
  catch { data = JSON.parse(JSON.stringify(defaults)); }
  let movementKind = "giris", catalogKind = "products";
  const save = () => localStorage.setItem("kamera-stok-demo", JSON.stringify(data));
  const notice = (msg) => { $("#notice").textContent = msg; };
  const audit = (action) => { data.audit.unshift({date:new Date().toLocaleString("tr-TR"),user:"Demo Kullanıcı",action}); };
  const fmt = (p) => `${p.qty} ${p.unit}`;
  const escapeHtml = (s) => String(s).replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
  function renderStock() {
    const q = ($("#searchStock").value || "").toLocaleLowerCase("tr");
    const wh = $("#warehouseFilter").value;
    const rows = data.products.filter(p => (!wh || p.warehouse===wh) && [p.code,p.name,p.category].some(v=>v.toLocaleLowerCase("tr").includes(q)));
    const row = p => `<tr><td>${escapeHtml(p.warehouse)}</td><td>${escapeHtml(p.code)}</td><td>${escapeHtml(p.name)}</td><td>${escapeHtml(p.category)}</td><td>${fmt(p)}</td><td>${p.min} ${p.unit}</td></tr>`;
    $("#stockRows").innerHTML = rows.map(row).join("") || `<tr><td colspan="6">Kayıt bulunamadı.</td></tr>`;
    const critical = rows.filter(p=>p.qty<p.min);
    $("#criticalRows").innerHTML = critical.map(row).join("") || `<tr><td colspan="6">Kritik stok kaydı yok.</td></tr>`;
    $("#metricProducts").textContent = new Set(rows.map(p=>p.id)).size;
    $("#metricCritical").textContent = critical.length;
  }
  function renderCatalog() {
    const names = {products:"Ürünler",categories:"Kategoriler",warehouses:"Depolar",suppliers:"Tedarikçiler"};
    $("#catalogTitle").textContent = names[catalogKind];
    const list = catalogKind==="products" ? data.products : [...new Set(data.products.map(p=>p[catalogKind==="categories"?"category":"warehouse"]))].map((name,i)=>({id:i+1,name}));
    $("#catalogRows").innerHTML = list.map(p=>catalogKind==="products"
      ? `<tr><td>${escapeHtml(p.code)}</td><td>${escapeHtml(p.name)}</td><td>${escapeHtml(p.category)}</td><td>${p.unit}</td><td>${fmt(p)}</td><td><button class="danger small" data-delete="${p.id}">Sil</button></td></tr>`
      : `<tr><td>—</td><td>${escapeHtml(p.name)}</td><td>—</td><td>—</td><td>—</td><td>—</td></tr>`).join("");
    $$("#catalogTabs .tab").forEach(b=>b.classList.toggle("active",b.dataset.catalog===catalogKind));
  }
  function renderUsers(){ $("#userRows").innerHTML=data.users.map(u=>`<tr><td>${escapeHtml(u.name)}</td><td>${escapeHtml(u.email)}</td><td>${escapeHtml(u.role)}</td></tr>`).join(""); }
  function renderAudit(){ $("#auditRows").innerHTML=data.audit.map(a=>`<tr><td>${escapeHtml(a.date)}</td><td>${escapeHtml(a.user)}</td><td>${escapeHtml(a.action)}</td></tr>`).join("") || `<tr><td colspan="3">Henüz işlem yok.</td></tr>`; }
  function renderReport(){
    const from=$("#dateFrom").value, to=$("#dateTo").value;
    $("#reportRows").innerHTML=data.movements.filter(m=>(!from||m.date>=from)&&(!to||m.date<=to)).map(m=>`<tr><td>${escapeHtml(m.date)}</td><td>${escapeHtml(m.kind)}</td><td>${escapeHtml(m.product)}</td><td>${escapeHtml(m.source)}</td><td>${escapeHtml(m.target)}</td><td>${escapeHtml(m.qty)}</td><td>${escapeHtml(m.user)}</td><td>${escapeHtml(m.note)}</td></tr>`).join("") || `<tr><td colspan="8">Kayıt bulunamadı.</td></tr>`;
  }
  function renderAll(){ renderStock();renderCatalog();renderUsers();renderAudit();renderReport(); }
  function navigate(){
    const page=(location.hash.slice(1)||"home").split("?")[0];
    const valid=["home","stock","catalog","users","audit","report","profile"].includes(page)?page:"home";
    $$(".page").forEach(el=>el.hidden=el.id!==`page-${valid}`);
    $$("#menu a").forEach(a=>a.toggleAttribute("aria-current",a.dataset.page===valid));
    document.body.classList.toggle("app-layout",true);
    renderAll();
  }
  const toggle=$(".menu-toggle");
  if(toggle){
    const show=open=>{document.body.classList.toggle("folded",!open);toggle.setAttribute("aria-expanded",String(open));};
    show(localStorage.getItem("stok-menu")!=="closed");
    toggle.addEventListener("click",()=>{const open=toggle.getAttribute("aria-expanded")==="false";show(open);localStorage.setItem("stok-menu",open?"open":"closed");});
  }
  window.addEventListener("hashchange",navigate);
  $("#filterForm").addEventListener("submit",e=>{e.preventDefault();renderStock();});
  $("#filterForm").addEventListener("reset",()=>setTimeout(renderStock));
  $$("#movementTabs .tab").forEach(b=>b.addEventListener("click",()=>{
    movementKind=b.dataset.kind;
    $$("#movementTabs .tab").forEach(x=>x.classList.toggle("active",x===b));
    const labels={giris:"Giriş",cikis:"Çıkış",transfer:"Transfer",sayim:"Sayım"};
    $("#movementTitle").textContent=labels[movementKind];
    $("#sourceWrap").hidden=movementKind==="giris";
    $("#targetWrap").hidden=!(movementKind==="giris"||movementKind==="transfer");
    $("#supplierWrap").hidden=movementKind!=="giris";
    $("#quantityLabel").textContent=movementKind==="sayim"?"Fiziksel sayım sonucu":"Miktar";
  }));
  $("#movementProduct").innerHTML=data.products.map(p=>`<option value="${p.id}">${escapeHtml(p.code)} · ${escapeHtml(p.name)} (${p.unit})</option>`).join("");
  $("#movementForm").addEventListener("submit",e=>{
    e.preventDefault(); const p=data.products.find(x=>x.id===Number($("#movementProduct").value)); const n=Number($("#quantity").value);
    if(!p||!Number.isFinite(n)||n<=0)return;
    const kind={giris:"Giriş",cikis:"Çıkış",transfer:"Transfer",sayim:"Sayım"}[movementKind];
    if(movementKind==="giris")p.qty+=n;
    if(movementKind==="cikis"){if(p.qty<n){notice("Örnek işlem: stok miktarı yetersiz.");return;}p.qty-=n;}
    if(movementKind==="sayim")p.qty=n;
    if(movementKind==="transfer"){if(p.warehouse===$("#target").value){notice("Kaynak ve hedef depo aynı olamaz.");return;}p.warehouse=$("#target").value;}
    data.movements.unshift({date:new Date().toISOString().slice(0,10),kind,product:p.name,source:$("#source").value,target:$("#target").value,qty:`${n} ${p.unit}`,user:"Demo Kullanıcı",note:$("#note").value});
    audit(`${kind}: ${p.name} (${n} ${p.unit})`);save();renderAll();notice("Örnek işlem tarayıcıya kaydedildi.");
    $("#movementForm").reset();
  });
  $$("#catalogTabs .tab").forEach(b=>b.addEventListener("click",()=>{catalogKind=b.dataset.catalog;renderCatalog();}));
  $("#catalogForm").addEventListener("submit",e=>{
    e.preventDefault();
    if(catalogKind!=="products"){notice("Bu örnek sürümde yalnızca ürün kaydı ekleme etkin.");return;}
    const code=$("#newCode").value.trim(),name=$("#newName").value.trim();
    if(!code||!name){notice("Kod ve ürün adı gerekli.");return;}
    if(data.products.some(p=>p.code===code)){notice("Bu ürün kodu zaten var.");return;}
    data.products.push({id:Math.max(0,...data.products.map(p=>p.id))+1,code,name,category:$("#newCategory").value.trim()||"Genel",unit:$("#newUnit").value,min:Number($("#newMin").value)||0,qty:0,warehouse:"Ana Depo"});
    audit(`Ürün eklendi: ${name}`);save();renderAll();e.target.reset();notice("Örnek ürün eklendi.");
  });
  $("#catalogRows").addEventListener("click",e=>{
    const id=Number(e.target.dataset.delete);if(!id)return;
    data.products=data.products.filter(p=>p.id!==id);audit(`Ürün #${id} silindi`);save();renderAll();notice("Ürün demo listesinden silindi.");
  });
  $("#userForm").addEventListener("submit",e=>{
    e.preventDefault();const email=$("#userEmail").value.trim();
    if(data.users.some(u=>u.email===email)){notice("Bu e-posta zaten listede.");return;}
    data.users.push({name:$("#userName").value.trim(),email,role:$("#userRole").value});audit(`Kullanıcı eklendi: ${email}`);save();renderUsers();renderAudit();e.target.reset();notice("Örnek kullanıcı listeye eklendi; gerçek hesap oluşturulmadı.");
  });
  $("#reportFilter").addEventListener("submit",e=>{e.preventDefault();renderReport();});
  $("#resetDemo").addEventListener("click",()=>{if(confirm("Demo verileri sıfırlansın mı?")){data=JSON.parse(JSON.stringify(defaults));save();renderAll();notice("Demo verileri sıfırlandı.");}});
  renderAll();navigate();
})();