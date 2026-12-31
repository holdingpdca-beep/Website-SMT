/* ============================================================
   SMT JEWELRY — Panel Admin (terhubung ke server / MySQL)
   Login diverifikasi di server, setiap perubahan otomatis
   disimpan ke database, gambar diunggah ke Alibaba OSS (lokal: folder /uploads).
   ============================================================ */

let D = (typeof SMT_DEFAULT !== "undefined") ? structuredClone(SMT_DEFAULT) : {};

/* ---------- Toast ---------- */
function toast(msg) {
  let t = document.getElementById("toast");
  if (!t) { t = document.createElement("div"); t.id = "toast"; t.className = "toast"; document.body.appendChild(t); }
  t.textContent = msg; t.classList.add("show");
  clearTimeout(t._h); t._h = setTimeout(() => t.classList.remove("show"), 2200);
}

/* ---------- Penyimpanan ke server ----------
   saveData(D) dipanggil di banyak tempat oleh kode form di bawah.
   Di sini fungsinya di-override: perubahan dijadwalkan lalu
   dikirim (POST) ke server. Mengembalikan true agar pemanggil lama
   (mis. `if (saveData(D))`) tetap bekerja. */
let _syncTimer = null;
function saveData(d) {
  if (d) D = d;
  clearTimeout(_syncTimer);
  _syncTimer = setTimeout(() => syncNow(true), 500);
  return true;
}
async function syncNow(silent) {
  try {
    await SMT_API.saveContent(D);
    if (!silent) toast("✔ Perubahan disimpan ke server");
  } catch (e) {
    if (e && e.status === 401) {
      toast("Sesi berakhir — silakan login kembali");
      setTimeout(doLogout, 800);
    } else {
      alert("Gagal menyimpan ke server: " + (e.message || e) + "\nPastikan XAMPP (Apache + MySQL) menyala.");
    }
  }
}
/* persist() = simpan sekarang + tampilkan notifikasi (dipakai tombol "Simpan ...") */
function persist() { clearTimeout(_syncTimer); syncNow(false); }

/* Ambil konten terbaru dari server ke dalam D */
async function loadFromServer() {
  try {
    const d = await SMT_API.getContent();
    const base = (typeof SMT_DEFAULT !== "undefined") ? structuredClone(SMT_DEFAULT) : {};
    D = Object.assign(base, d || {});
  } catch (e) {
    console.warn("Gagal memuat data dari server.", e);
  }
}

/* ---------- Login ---------- */
function isLogged() { return sessionStorage.getItem(SMT_AUTH) === "1"; }
async function doLogin() {
  const pass = document.getElementById("loginPass").value;
  const btn = document.getElementById("loginBtn");
  if (btn) { btn.disabled = true; btn.textContent = "Memeriksa..."; }
  try {
    const res = await SMT_API.login(pass);
    if (res && res.ok) {
      sessionStorage.setItem(SMT_AUTH, "1");
      await loadFromServer();
      showApp();
    } else {
      document.getElementById("loginErr").hidden = false;
    }
  } catch (e) {
    alert("Tidak bisa terhubung ke server. Pastikan XAMPP (Apache + MySQL) menyala dan website dibuka lewat http://localhost/...");
  } finally {
    if (btn) { btn.disabled = false; btn.textContent = "Masuk"; }
  }
}
function doLogout() {
  sessionStorage.removeItem(SMT_AUTH);
  SMT_API.logout().finally(() => location.reload());
}

function showApp() {
  document.getElementById("loginView").hidden = true;
  document.getElementById("appView").hidden = false;
  switchPanel("dashboard");
}

/* ---------- Navigasi panel ---------- */
function switchPanel(name) {
  document.querySelectorAll(".admin-panel").forEach(p => p.classList.toggle("active", p.id === "panel-" + name));
  document.querySelectorAll(".admin-nav button").forEach(b => b.classList.toggle("active", b.dataset.p === name));
  if (name === "dashboard") renderDashboard();
  if (name === "hero") renderHeroForm();
  if (name === "products") renderProductsTable();
  if (name === "categories") renderCategoriesTable();
  if (name === "promotions") renderPromoTable();
  if (name === "journal") renderJournalTable();
  if (name === "stores") renderStoresTable();
  if (name === "about") renderAboutForm();
  if (name === "settings") renderSettings();
}

/* ---------- Dashboard ---------- */
function renderDashboard() {
  document.getElementById("panel-dashboard").innerHTML = `
    <div class="admin-topbar"><h2 style="font-family:var(--font-sans)">Dashboard</h2></div>
    <div class="stat-row">
      <div class="stat"><b>${D.products.length}</b><small>Produk</small></div>
      <div class="stat"><b>${D.categories.length}</b><small>Kategori</small></div>
      <div class="stat"><b>${D.promotions.length}</b><small>Promo</small></div>
      <div class="stat"><b>${D.stores.length}</b><small>Toko</small></div>
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Selamat datang 👋</h3>
      <p class="muted">Gunakan menu di kiri untuk mengubah isi website. Setiap perubahan tersimpan ke <b>server (database)</b> dan langsung tampil untuk semua pengunjung.</p>
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
        <a class="btn btn-outline" href="index.html" target="_blank">Lihat Website ↗</a>
        <button class="btn btn-ghost" onclick="exportJSON()">⬇ Backup Data (JSON)</button>
        <label class="btn btn-ghost" style="cursor:pointer">⬆ Restore Data
          <input type="file" accept="application/json" hidden onchange="importJSON(event)">
        </label>
      </div>
    </div>`;
}

/* ---------- Hero / Homepage ---------- */
function renderHeroForm() {
  const h = D.hero, b = D.banner;
  if (!Array.isArray(h.images)) h.images = heroImages(h); // migrasi data lama
  document.getElementById("panel-hero").innerHTML = `
    <div class="admin-topbar"><h2 style="font-family:var(--font-sans)">Homepage (Hero & Banner)</h2></div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Gambar Slideshow Hero</h3>
      <p class="muted" style="font-size:13px;margin-top:-4px">Gambar akan berjalan otomatis di bagian atas homepage. Tambahkan 2 gambar atau lebih.</p>
      <div id="heroImages" class="img-manager"></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
        <label class="btn btn-sm" style="cursor:pointer">⬆ Upload Gambar
          <input type="file" accept="image/*" multiple hidden onchange="addHeroFiles(event)">
        </label>
        <button class="btn btn-ghost btn-sm" onclick="addHeroUrl()">+ Tambah via URL</button>
      </div>
      <div class="field" style="max-width:260px;margin-top:16px">
        <label>Kecepatan ganti gambar (detik)</label>
        <input id="h_interval" type="number" min="1" step="1" value="${Math.round((h.interval || 4000) / 1000)}">
      </div>
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Teks Hero Utama</h3>
      ${inp2("Eyebrow (teks kecil atas)", "h_eyebrow", h.eyebrow)}
      ${inp2("Judul Besar", "h_title", h.title)}
      ${inp2("Sub-judul", "h_lead", h.lead)}
      ${inp2("Deskripsi", "h_text", h.text)}
      ${inp2("Teks Tombol", "h_cta", h.cta)}
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Fitur / Keunggulan (3 kotak di homepage)</h3>
      <p class="muted" style="font-size:13px;margin-top:-4px">Mis. "Jewelry & Logam Mulia", "5 Store", "Trusted".</p>
      ${(D.features || []).map((f, i) => `
        <div class="grid-2">
          ${inp("Ikon " + (i + 1) + " (emoji)", "f_icon" + i, f.icon)}
          ${inp2("Judul " + (i + 1), "f_title" + i, f.title)}
        </div>
        ${inp2("Keterangan " + (i + 1), "f_sub" + i, f.sub)}
        <div class="line" style="margin:8px 0 14px"></div>`).join("")}
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Banner "A Brighter You"</h3>
      ${inp2("Judul", "b_title", b.title)}
      ${inp2("Teks", "b_text", b.text)}
      ${inp2("Teks Tombol", "b_cta", b.cta)}
      ${inpImage("Gambar Banner", "b_image", b.image)}
    </div>
    <button class="btn" onclick="saveHero()">Simpan Perubahan Teks</button>`;
  renderHeroImagesList();
}
function renderHeroImagesList() {
  const wrap = document.getElementById("heroImages");
  const imgs = D.hero.images || [];
  if (!imgs.length) { wrap.innerHTML = `<div class="img-empty">Belum ada gambar. Klik "Upload Gambar" untuk menambahkan.</div>`; return; }
  wrap.innerHTML = imgs.map((src, i) => `
    <div class="img-tile">
      <div class="thumb" style="background-image:url('${cssUrl(src)}')"></div>
      <div class="bar">
        <button onclick="moveHeroImg(${i},-1)" ${i === 0 ? "disabled style=opacity:.4" : ""}>←</button>
        <button onclick="moveHeroImg(${i},1)" ${i === imgs.length - 1 ? "disabled style=opacity:.4" : ""}>→</button>
        <button class="del" onclick="delHeroImg(${i})">🗑</button>
      </div>
    </div>`).join("");
}
function addHeroFiles(e) {
  const files = Array.from(e.target.files || []);
  if (!files.length) return;
  let done = 0, added = 0;
  toast("Mengunggah " + files.length + " gambar...");
  files.forEach(f => resizeImageFile(f, 1600, 0.82, async (dataUrl) => {
    if (dataUrl) {
      try { const r = await SMT_API.uploadImage(dataUrl); D.hero.images.push(r.url); added++; }
      catch (err) { console.warn("Upload gagal:", err); }
    }
    if (++done === files.length) {
      saveData(D);
      renderHeroImagesList();
      toast(added ? ("✔ " + added + " gambar ditambahkan") : "Gagal mengunggah gambar");
    }
  }));
  e.target.value = "";
}
function addHeroUrl() {
  const url = prompt("Masukkan URL gambar (https://...)");
  if (!url) return;
  D.hero.images.push(url.trim());
  saveData(D); renderHeroImagesList(); toast("✔ Gambar ditambahkan");
}
function delHeroImg(i) { D.hero.images.splice(i, 1); saveData(D); renderHeroImagesList(); toast("Gambar dihapus"); }
function moveHeroImg(i, dir) {
  const j = i + dir; const a = D.hero.images;
  if (j < 0 || j >= a.length) return;
  [a[i], a[j]] = [a[j], a[i]]; saveData(D); renderHeroImagesList();
}
function saveHero() {
  const secs = Math.max(1, Number(val("h_interval")) || 4);
  D.hero.eyebrow = val2("h_eyebrow"); D.hero.title = val2("h_title"); D.hero.lead = val2("h_lead");
  D.hero.text = val2("h_text"); D.hero.cta = val2("h_cta"); D.hero.interval = secs * 1000;
  D.features = (D.features || []).map((_, i) => ({ icon: val("f_icon" + i), title: val2("f_title" + i), sub: val2("f_sub" + i) }));
  D.banner = { title: val2("b_title"), text: val2("b_text"), cta: val2("b_cta"), image: val("b_image") };
  persist();
}

/* ---------- Produk ---------- */
function renderProductsTable() {
  document.getElementById("panel-products").innerHTML = `
    <div class="admin-topbar">
      <h2 style="font-family:var(--font-sans)">Produk</h2>
      <button class="btn" onclick="editProduct(-1)">+ Tambah Produk</button>
    </div>
    <table class="data-table">
      <thead><tr><th>Kode</th><th>Nama</th><th>Tipe</th><th>Kategori</th><th>Harga</th><th></th></tr></thead>
      <tbody>
        ${D.products.map((p, i) => `
          <tr>
            <td>${esc(p.id)}</td><td>${esc(t(p.name))}</td><td><span class="tag">${esc(PRODUCT_TYPES[productType(p)].label)}</span></td><td><span class="tag">${esc(p.category)}</span></td><td>${rupiah(p.price)}</td>
            <td><div class="row-acts">
              <button class="btn btn-ghost btn-sm" onclick="editProduct(${i})">Edit</button>
              <button class="btn btn-danger btn-sm" onclick="delProduct(${i})">Hapus</button>
            </div></td>
          </tr>`).join("")}
      </tbody>
    </table>`;
}
/* Field spesifikasi menyesuaikan tipe produk (jewelry / logam / electronics) */
function specFieldsHTML(type, p) {
  const t = PRODUCT_TYPES[type] || PRODUCT_TYPES.jewelry;
  const fields = t.fields.map(f => inp(f.label, "p_f_" + f.key, p[f.key] || ""));
  let html = "";
  for (let k = 0; k < fields.length; k += 2) html += `<div class="grid-2">${fields[k] || ""}${fields[k + 1] || ""}</div>`;
  return html;
}
function editProduct(i) {
  const p = i < 0 ? { id: "SMT-", name: "", category: D.categories[0]?.name || "Rings", type: "jewelry", price: 0, image: "", material: "18K Gold", stone: "Natural Diamond", color: "", size: "", desc: "" } : D.products[i];
  const type = productType(p);
  const catOpts = D.categories.map(c => `<option ${c.name === p.category ? "selected" : ""}>${esc(c.name)}</option>`).join("");
  const typeOpts = Object.keys(PRODUCT_TYPES).map(k => `<option value="${k}" ${k === type ? "selected" : ""}>${PRODUCT_TYPES[k].label}</option>`).join("");
  openModal(i < 0 ? "Tambah Produk" : "Edit Produk", `
    <div class="grid-2">
      ${inp("Kode Produk", "p_id", p.id)}
      ${inp("Nama Produk", "p_name", p.name)}
    </div>
    <div class="grid-2">
      ${sel("Tipe Produk", "p_type", typeOpts)}
      ${sel("Kategori", "p_cat", catOpts)}
    </div>
    ${inp("Harga (angka saja)", "p_price", p.price)}
    ${inpImage("Gambar Produk", "p_image", p.image, "Kosongkan untuk placeholder")}
    <div id="p_specwrap">${specFieldsHTML(type, p)}</div>
    ${txt("Deskripsi", "p_desc", p.desc)}
  `, () => {
    const tp = val("p_type") || "jewelry";
    const obj = { id: val("p_id"), name: val("p_name"), category: val("p_cat"), type: tp, price: Number(val("p_price")) || 0, image: val("p_image"), desc: val("p_desc") };
    (PRODUCT_TYPES[tp] || PRODUCT_TYPES.jewelry).fields.forEach(f => obj[f.key] = val("p_f_" + f.key));
    if (i < 0) D.products.push(obj); else D.products[i] = obj;
    saveData(D); closeModal(); renderProductsTable(); toast("✔ Produk disimpan");
  });
  // Ganti field spesifikasi saat tipe produk diubah
  const typeSel = document.getElementById("p_type");
  if (typeSel) typeSel.onchange = () => { document.getElementById("p_specwrap").innerHTML = specFieldsHTML(typeSel.value, p); };
}
function delProduct(i) { if (confirm("Hapus produk ini?")) { D.products.splice(i, 1); saveData(D); renderProductsTable(); toast("Produk dihapus"); } }

/* ---------- Kategori ---------- */
function renderCategoriesTable() {
  document.getElementById("panel-categories").innerHTML = `
    <div class="admin-topbar">
      <h2 style="font-family:var(--font-sans)">Kategori</h2>
      <button class="btn" onclick="editCat(-1)">+ Tambah Kategori</button>
    </div>
    <table class="data-table">
      <thead><tr><th>Nama</th><th>Grup</th><th>Gambar</th><th></th></tr></thead>
      <tbody>${D.categories.map((c, i) => `
        <tr><td>${esc(c.name)}</td><td><span class="tag">${catGroup(c) === "electronics" ? "Elektronik" : "Jewelry"}</span></td><td class="muted">${esc(c.image) || "(placeholder)"}</td>
        <td><div class="row-acts">
          <button class="btn btn-ghost btn-sm" onclick="editCat(${i})">Edit</button>
          <button class="btn btn-danger btn-sm" onclick="delCat(${i})">Hapus</button>
        </div></td></tr>`).join("")}</tbody>
    </table>`;
}
function editCat(i) {
  const c = i < 0 ? { name: "", image: "", group: "jewelry" } : D.categories[i];
  const g = catGroup(c);
  const groupOpts = `<option value="jewelry" ${g === "jewelry" ? "selected" : ""}>Jewelry / Logam Mulia</option><option value="electronics" ${g === "electronics" ? "selected" : ""}>Elektronik Second</option>`;
  openModal(i < 0 ? "Tambah Kategori" : "Edit Kategori",
    inp("Nama Kategori", "c_name", c.name) + sel("Grup", "c_group", groupOpts) + inpImage("Gambar Kategori", "c_image", c.image),
    () => { const obj = { name: val("c_name"), group: val("c_group") || "jewelry", image: val("c_image") }; if (i < 0) D.categories.push(obj); else D.categories[i] = obj; saveData(D); closeModal(); renderCategoriesTable(); toast("✔ Kategori disimpan"); });
}
function delCat(i) { if (confirm("Hapus kategori ini?")) { D.categories.splice(i, 1); saveData(D); renderCategoriesTable(); toast("Kategori dihapus"); } }

/* ---------- Promosi ---------- */
function renderPromoTable() {
  const ph2 = D.promoHero;
  document.getElementById("panel-promotions").innerHTML = `
    <div class="admin-topbar">
      <h2 style="font-family:var(--font-sans)">Promosi</h2>
      <button class="btn" onclick="editPromo(-1)">+ Tambah Promo</button>
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Banner Promo Utama</h3>
      <div class="grid-2">${inp("Judul", "ph_title", ph2.title)}${inp("Diskon Besar (mis. 30%)", "ph_big", ph2.big)}</div>
      <div class="grid-2">${inp("Label Atas", "ph_note", ph2.note)}${inp("Sub-teks", "ph_sub", ph2.sub)}</div>
      ${inp("Teks Tombol", "ph_cta", ph2.cta)}
      ${inpImage("Gambar Banner Promo", "ph_image", ph2.image)}
      <button class="btn btn-outline btn-sm" onclick="savePromoHero()">Simpan Banner</button>
    </div>
    <table class="data-table">
      <thead><tr><th>Judul</th><th>Teks</th><th>Tanggal</th><th></th></tr></thead>
      <tbody>${D.promotions.map((p, i) => `
        <tr><td>${esc(t(p.title))}</td><td>${esc(t(p.text) || "")}</td><td>${esc(p.date || "")}</td>
        <td><div class="row-acts">
          <button class="btn btn-ghost btn-sm" onclick="editPromo(${i})">Edit</button>
          <button class="btn btn-danger btn-sm" onclick="delPromo(${i})">Hapus</button>
        </div></td></tr>`).join("")}</tbody>
    </table>`;
}
function savePromoHero() {
  D.promoHero = { title: val("ph_title"), big: val("ph_big"), note: val("ph_note"), sub: val("ph_sub"), cta: val("ph_cta"), image: val("ph_image") };
  persist();
}
function editPromo(i) {
  const p = i < 0 ? { title: "", text: "", date: "", image: "" } : D.promotions[i];
  openModal(i < 0 ? "Tambah Promo" : "Edit Promo",
    inp("Judul", "pr_title", p.title) + inp("Teks", "pr_text", p.text) + inp("Tanggal", "pr_date", p.date) + inpImage("Gambar Promo", "pr_image", p.image),
    () => { const obj = { title: val("pr_title"), text: val("pr_text"), date: val("pr_date"), image: val("pr_image") }; if (i < 0) D.promotions.push(obj); else D.promotions[i] = obj; saveData(D); closeModal(); renderPromoTable(); toast("✔ Promo disimpan"); });
}
function delPromo(i) { if (confirm("Hapus promo ini?")) { D.promotions.splice(i, 1); saveData(D); renderPromoTable(); toast("Promo dihapus"); } }

/* ---------- Journal ---------- */
function renderJournalTable() {
  document.getElementById("panel-journal").innerHTML = `
    <div class="admin-topbar">
      <h2 style="font-family:var(--font-sans)">Journal / Inspirasi</h2>
      <button class="btn" onclick="editJournal(-1)">+ Tambah Artikel</button>
    </div>
    <table class="data-table">
      <thead><tr><th>Judul</th><th>Tanggal</th><th></th></tr></thead>
      <tbody>${D.journal.map((j, i) => `
        <tr><td>${esc(t(j.title))}</td><td>${esc(j.date || "")}</td>
        <td><div class="row-acts">
          <button class="btn btn-ghost btn-sm" onclick="editJournal(${i})">Edit</button>
          <button class="btn btn-danger btn-sm" onclick="delJournal(${i})">Hapus</button>
        </div></td></tr>`).join("")}</tbody>
    </table>`;
}
function editJournal(i) {
  const j = i < 0 ? { title: "", date: "", image: "" } : D.journal[i];
  openModal(i < 0 ? "Tambah Artikel" : "Edit Artikel",
    inp("Judul", "j_title", j.title) + inp("Tanggal", "j_date", j.date) + inpImage("Gambar Artikel", "j_image", j.image),
    () => { const obj = { title: val("j_title"), date: val("j_date"), image: val("j_image") }; if (i < 0) D.journal.push(obj); else D.journal[i] = obj; saveData(D); closeModal(); renderJournalTable(); toast("✔ Artikel disimpan"); });
}
function delJournal(i) { if (confirm("Hapus artikel ini?")) { D.journal.splice(i, 1); saveData(D); renderJournalTable(); toast("Artikel dihapus"); } }

/* ---------- Toko ---------- */
function renderStoresTable() {
  document.getElementById("panel-stores").innerHTML = `
    <div class="admin-topbar">
      <h2 style="font-family:var(--font-sans)">Toko</h2>
      <button class="btn" onclick="editStore(-1)">+ Tambah Toko</button>
    </div>
    <table class="data-table">
      <thead><tr><th>Nama</th><th>Kota</th><th>Alamat</th><th></th></tr></thead>
      <tbody>${D.stores.map((s, i) => `
        <tr><td>${esc(t(s.name))}</td><td><span class="tag">${esc(s.city)}</span></td><td class="muted">${esc(t(s.address))}</td>
        <td><div class="row-acts">
          <button class="btn btn-ghost btn-sm" onclick="editStore(${i})">Edit</button>
          <button class="btn btn-danger btn-sm" onclick="delStore(${i})">Hapus</button>
        </div></td></tr>`).join("")}</tbody>
    </table>`;
}
function editStore(i) {
  const s = i < 0 ? { name: "", city: "", address: "", hours: "Mon - Sun : 10.00 - 21.00", maps: "", image: "" } : D.stores[i];
  openModal(i < 0 ? "Tambah Toko" : "Edit Toko", `
    <div class="grid-2">${inp("Nama Toko", "s_name", s.name)}${inp("Kota (untuk filter)", "s_city", s.city)}</div>
    ${inp2("Alamat", "s_address", s.address)}
    ${inp2("Jam Buka", "s_hours", s.hours)}
    ${inp("Link Google Maps", "s_maps", s.maps, "Kosongkan untuk pencarian otomatis")}
    ${inpImage("Gambar Toko", "s_image", s.image)}
  `, () => {
    const obj = { name: val("s_name"), city: val("s_city"), address: val2("s_address"), hours: val2("s_hours"), maps: val("s_maps"), image: val("s_image") };
    if (i < 0) D.stores.push(obj); else D.stores[i] = obj; saveData(D); closeModal(); renderStoresTable(); toast("✔ Toko disimpan");
  });
}
function delStore(i) { if (confirm("Hapus toko ini?")) { D.stores.splice(i, 1); saveData(D); renderStoresTable(); toast("Toko dihapus"); } }

/* ---------- About ---------- */
function renderAboutForm() {
  const a = D.about;
  document.getElementById("panel-about").innerHTML = `
    <div class="admin-topbar"><h2 style="font-family:var(--font-sans)">About Us</h2></div>
    <div class="card">
      ${inp2("Eyebrow", "a_eyebrow", a.eyebrow)}
      ${inp2("Judul", "a_title", a.title)}
      ${txt2("Cerita / Teks", "a_text", a.text)}
      ${inpImage("Gambar", "a_image", a.image)}
      ${inp2("Kutipan (Quote)", "a_quote", a.quote)}
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Timeline (5 titik)</h3>
      <div id="tl-rows">
        ${a.timeline.map((tl, i) => `
          <div class="field" style="margin-bottom:6px">
            <div class="grid-2">${inp("Tahun " + (i+1), "tl_y" + i, t(tl.year, "id"))}<div></div></div>
            ${inp2("Keterangan " + (i+1), "tl_l" + i, tl.label)}
          </div>
          <div class="line" style="margin:4px 0 12px"></div>`).join("")}
      </div>
    </div>
    <button class="btn" onclick="saveAbout()">Simpan Perubahan</button>`;
}
function saveAbout() {
  const tl = D.about.timeline.map((_, i) => ({ year: val("tl_y" + i), label: val2("tl_l" + i) }));
  D.about = { eyebrow: val2("a_eyebrow"), title: val2("a_title"), text: val2("a_text"), image: val("a_image"), quote: val2("a_quote"), timeline: tl };
  persist();
}

/* ---------- Settings ---------- */
function renderSettings() {
  document.getElementById("panel-settings").innerHTML = `
    <div class="admin-topbar"><h2 style="font-family:var(--font-sans)">Pengaturan</h2></div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Brand & Kontak</h3>
      <div class="grid-2">${inp("Nama Brand", "set_name", D.brand.name)}${inp("Sub Brand", "set_sub", D.brand.sub)}</div>
      ${inpImage("Logo (dipakai di header & footer)", "set_logo", D.brand.logo, "Kosongkan untuk memakai teks nama brand")}
      ${inp("Nomor WhatsApp (mis. 628123456789)", "set_wa", D.brand.whatsapp)}
      <button class="btn btn-outline btn-sm" onclick="saveBrand()">Simpan Brand</button>
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Ganti Password Admin</h3>
      <div class="field"><label>Password Lama</label><input type="password" id="set_pass_old" placeholder="Password saat ini"></div>
      <div class="field"><label>Password Baru</label><input type="password" id="set_pass" placeholder="Minimal 12 karakter"><small class="muted">Minimal 12 karakter, kombinasi huruf & angka.</small></div>
      <button class="btn btn-outline btn-sm" onclick="savePass()">Simpan Password</button>
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Riwayat Versi Konten</h3>
      <p class="muted" style="font-size:13px">Setiap simpan tercatat otomatis. Pulihkan ke versi sebelumnya bila ada kesalahan.</p>
      <div id="historyList" class="muted" style="font-size:13px">Memuat…</div>
      <button class="btn btn-ghost btn-sm" style="margin-top:10px" onclick="loadHistory()">↻ Muat Ulang Riwayat</button>
    </div>
    <div class="card">
      <h3 style="font-family:var(--font-sans)">Data</h3>
      <p class="muted">Backup untuk menyimpan salinan data, atau reset ke tampilan awal.</p>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button class="btn btn-ghost" onclick="exportJSON()">⬇ Backup Data</button>
        <label class="btn btn-ghost" style="cursor:pointer">⬆ Restore Data<input type="file" accept="application/json" hidden onchange="importJSON(event)"></label>
        <button class="btn btn-danger" onclick="doReset()">↺ Reset ke Awal</button>
      </div>
    </div>`;
  loadHistory();
}
function saveBrand() { D.brand.name = val("set_name"); D.brand.sub = val("set_sub"); D.brand.logo = val("set_logo"); D.brand.whatsapp = val("set_wa"); persist(); }
function savePass() {
  const oldp = val("set_pass_old");
  const p = val("set_pass");
  if (!oldp) { alert("Masukkan password lama terlebih dahulu."); return; }
  if (!p || p.length < 12) { alert("Password baru minimal 12 karakter."); return; }
  SMT_API.setPassword(oldp, p)
    .then(() => {
      toast("✔ Password admin diperbarui");
      const a = document.getElementById("set_pass_old"); if (a) a.value = "";
      const b = document.getElementById("set_pass"); if (b) b.value = "";
    })
    .catch(e => alert("Gagal mengganti password: " + (e.message || e)));
}

/* ---------- Riwayat versi (M-5) ---------- */
async function loadHistory() {
  const el = document.getElementById("historyList");
  if (!el) return;
  el.textContent = "Memuat…";
  try {
    const vers = await SMT_API.listHistory();
    if (!vers.length) { el.textContent = "Belum ada riwayat."; return; }
    el.innerHTML = vers.map(v => `
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:7px 0;border-bottom:1px solid #eee">
        <span>#${esc(String(v.id))} · ${esc(v.updated_at || "")} <span class="tag">${esc(v.note || "")}</span></span>
        <button class="btn btn-ghost btn-sm" onclick="restoreVer(${Number(v.id)})">Pulihkan</button>
      </div>`).join("");
  } catch (e) {
    el.textContent = "Gagal memuat riwayat: " + (e.message || e);
  }
}
function restoreVer(id) {
  if (!confirm("Pulihkan konten ke versi #" + id + "?\nKonten saat ini akan diganti (versi sekarang tetap tersimpan sebagai riwayat baru).")) return;
  SMT_API.restoreVersion(id)
    .then(async () => { await loadFromServer(); toast("✔ Konten dipulihkan"); switchPanel("dashboard"); })
    .catch(e => alert("Gagal memulihkan: " + (e.message || e)));
}
function doReset() {
  const ans = prompt('PERINGATAN: ini mengganti SELURUH konten dengan data contoh awal.\nKetik RESET (huruf besar) untuk melanjutkan:');
  if (ans !== "RESET") { if (ans !== null) toast("Reset dibatalkan"); return; }
  SMT_API.reset()
    .then(async () => { await loadFromServer(); toast("Data direset ke awal"); switchPanel("dashboard"); })
    .catch(e => alert("Gagal reset: " + (e.message || e)));
}

/* ---------- Export / Import ---------- */
function exportJSON() {
  const blob = new Blob([JSON.stringify(D, null, 2)], { type: "application/json" });
  const a = document.createElement("a"); a.href = URL.createObjectURL(blob);
  a.download = "smt-jewelry-backup.json"; a.click(); URL.revokeObjectURL(a.href);
}
function importJSON(e) {
  const file = e.target.files[0]; if (!file) return;
  const r = new FileReader();
  r.onload = () => {
    try {
      const parsed = JSON.parse(r.result);
      if (!parsed || typeof parsed !== "object" || Array.isArray(parsed)
          || !Array.isArray(parsed.products) || !Array.isArray(parsed.stores)
          || typeof parsed.brand !== "object") {
        alert("File backup tidak sesuai format (harus berisi brand, products, stores).");
        return;
      }
      const base = (typeof SMT_DEFAULT !== "undefined") ? structuredClone(SMT_DEFAULT) : {};
      D = Object.assign(base, parsed);
      if (D.settings) delete D.settings.adminPassword;
      saveData(D);
      toast("✔ Data berhasil dimuat & disimpan ke server");
      switchPanel("dashboard");
    } catch { alert("File tidak valid."); }
  };
  r.readAsText(file);
}

/* ---------- Helper form ---------- */
function val(id) { const el = document.getElementById(id); return el ? el.value : ""; }

/* ---------- Helper form DWIBAHASA (Indonesia + English) ----------
   val2(base) -> { id, en } dari dua input <base>_id dan <base>_en.
   inp2/txt2 -> satu label dengan dua kolom (Indonesia & English),
   terisi otomatis dari data lama (t() menangani teks biasa & {id,en}). */
function val2(base) { return { id: val(base + "_id"), en: val(base + "_en") }; }
function inp2(label, base, value, hint) {
  const vi = esc(t(value, "id"));
  const ve = esc(t(value, "en"));
  return `<div class="field">
    <label>${label}</label>
    <div class="grid-2" style="gap:10px">
      <div><input id="${base}_id" value="${vi}"><small class="muted">🇮🇩 Indonesia</small></div>
      <div><input id="${base}_en" value="${ve}"><small class="muted">🇬🇧 English</small></div>
    </div>
    ${hint ? `<small class="muted">${hint}</small>` : ""}
  </div>`;
}
function txt2(label, base, value) {
  return `<div class="field">
    <label>${label}</label>
    <div class="grid-2" style="gap:10px">
      <div><textarea id="${base}_id">${esc(t(value, "id"))}</textarea><small class="muted">🇮🇩 Indonesia</small></div>
      <div><textarea id="${base}_en">${esc(t(value, "en"))}</textarea><small class="muted">🇬🇧 English</small></div>
    </div>
  </div>`;
}
function inp(label, id, value, hint) {
  return `<div class="field"><label>${label}</label><input id="${id}" value="${esc(value)}">${hint ? `<small class="muted">${hint}</small>` : ""}</div>`;
}
function txt(label, id, value) {
  return `<div class="field"><label>${label}</label><textarea id="${id}">${esc(value)}</textarea></div>`;
}
function sel(label, id, options) {
  return `<div class="field"><label>${label}</label><select id="${id}">${options}</select></div>`;
}
/* Kolom gambar dengan tombol Upload + pratinjau */
function inpImage(label, id, value, hint) {
  const v = String(value ?? "");
  const prevUrl = safeUrl(v);
  return `<div class="field">
    <label>${label}</label>
    <div class="img-input">
      <input id="${id}" value="${esc(v)}" placeholder="URL gambar atau klik Upload →">
      <label class="btn btn-ghost btn-sm" style="cursor:pointer;white-space:nowrap">⬆ Upload
        <input type="file" accept="image/*" hidden onchange="uploadTo('${id}', event)">
      </label>
    </div>
    <div class="img-prev" id="${id}_prev">${prevUrl ? `<img src="${esc(prevUrl)}">` : ""}</div>
    ${hint ? `<small class="muted">${hint}</small>` : ""}
  </div>`;
}
function uploadTo(id, e) {
  const f = e.target.files[0]; if (!f) return;
  toast("Mengunggah gambar...");
  resizeImageFile(f, 1400, 0.82, async (dataUrl) => {
    if (!dataUrl) { alert("Gagal memuat gambar."); return; }
    try {
      const r = await SMT_API.uploadImage(dataUrl);
      const input = document.getElementById(id); if (input) input.value = r.url;
      const prev = document.getElementById(id + "_prev"); if (prev) prev.innerHTML = `<img src="${esc(safeUrl(r.url))}">`;
      toast("✔ Gambar terunggah");
    } catch (err) {
      alert("Upload gagal: " + (err.message || err));
    }
  });
  e.target.value = "";
}

/* ---------- Modal ---------- */
let _onSave = null;
function openModal(title, bodyHTML, onSave) {
  document.getElementById("modalTitle").textContent = title;
  document.getElementById("modalBody").innerHTML = bodyHTML;
  document.getElementById("modalBack").classList.add("open");
  _onSave = onSave;
}
function closeModal() { document.getElementById("modalBack").classList.remove("open"); _onSave = null; }
function modalSave() { if (_onSave) _onSave(); }

/* ---------- Init ---------- */
document.addEventListener("DOMContentLoaded", async () => {
  await loadFromServer();
  const s = await SMT_API.session();
  if (s && s.authed) {
    sessionStorage.setItem(SMT_AUTH, "1");
    showApp();
  } else {
    sessionStorage.removeItem(SMT_AUTH);
  }
  document.getElementById("loginBtn").onclick = doLogin;
  document.getElementById("loginPass").addEventListener("keydown", e => { if (e.key === "Enter") doLogin(); });
  document.querySelectorAll(".admin-nav button").forEach(b => b.onclick = () => switchPanel(b.dataset.p));
  document.getElementById("logoutBtn").onclick = doLogout;
  document.getElementById("modalSaveBtn").onclick = modalSave;
  document.getElementById("modalCloseBtn").onclick = closeModal;
  document.getElementById("modalBack").addEventListener("click", e => { if (e.target.id === "modalBack") closeModal(); });
});
