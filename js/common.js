/* ============================================================
   SMT JEWELRY — Header & Footer bersama untuk semua halaman
   ============================================================ */

const NAV_ITEMS = [
  { key: "nav_home", href: "index.html" },
  // { key: "nav_collection", href: "collection.html" }, // DI-HOLD sementara — aktifkan lagi dengan menghapus komentar ini
  { key: "nav_about", href: "about.html" },
  { key: "nav_stores", href: "stores.html" }
  // { key: "nav_promotion", href: "promotion.html" },        // DI-HOLD sementara
  // { key: "nav_journal", href: "promotion.html#journal" }   // DI-HOLD sementara
];

/* ---------- Kamus label antarmuka (ID / EN) ----------
   Ini untuk LABEL tetap (menu, tombol, judul). Konten yang diisi admin
   diterjemahkan lewat t() memakai struktur { id, en }. */
const UI = {
  id: {
    nav_home: "Beranda", nav_about: "Tentang", nav_stores: "Toko",
    nav_collection: "Koleksi", nav_promotion: "Promosi", nav_journal: "Jurnal",
    f_explore: "Jelajahi", f_stores: "Toko", f_contact: "Kontak",
    f_about: "Tentang Kami", f_home: "Beranda",
    f_locations: "Lokasi Toko", f_rights: "Hak cipta dilindungi.",
    f_tagline: "Keanggunan abadi untuk setiap momen istimewa. Perhiasan & logam mulia pilihan dari Serba Mulia Group.",
    hero_stores: "Lihat Toko Kami", hero_about: "Tentang Kami",
    home_collection: "Koleksi Kami", home_collection_sub: "Perhiasan & logam mulia berkualitas.",
    about_values: "Nilai Kami", about_journey: "Perjalanan Kami",
    stores_eyebrow: "Toko Kami", stores_title: "Temukan SMT Terdekat", stores_sub: "Tersedia di beberapa lokasi di Indonesia.",
    stores_maps: "Lihat di Peta", stores_locations: "Lokasi Toko", stores_across: "Di seluruh Indonesia", stores_all: "Semua Lokasi",
    coming_soon: "Segera Hadir", back_home: "← Kembali ke Beranda",
    coming_collection: "Halaman koleksi sedang kami siapkan. Sementara itu, silakan hubungi kami lewat WhatsApp untuk menanyakan produk yang Anda cari.",
    coming_promo: "Promo dan artikel sedang kami siapkan. Untuk info penawaran terbaru, silakan hubungi kami lewat WhatsApp.",
    contact_title: "Hubungi Kami via WhatsApp"
  },
  en: {
    nav_home: "Home", nav_about: "About", nav_stores: "Stores",
    nav_collection: "Collection", nav_promotion: "Promotion", nav_journal: "Journal",
    f_explore: "Explore", f_stores: "Stores", f_contact: "Contact",
    f_about: "About Us", f_home: "Home",
    f_locations: "Store Locations", f_rights: "All rights reserved.",
    f_tagline: "Timeless elegance for every special moment. Jewelry & precious metals from Serba Mulia Group.",
    hero_stores: "See Our Stores", hero_about: "About Us",
    home_collection: "Our Collection", home_collection_sub: "Quality jewelry & precious metals.",
    about_values: "Our Values", about_journey: "Our Journey",
    stores_eyebrow: "Our Stores", stores_title: "Find SMT Near You", stores_sub: "Available in several locations across Indonesia.",
    stores_maps: "View on Maps", stores_locations: "Store Locations", stores_across: "Across Indonesia", stores_all: "All Locations",
    coming_soon: "Coming Soon", back_home: "← Back to Home",
    coming_collection: "Our collection page is being prepared. Meanwhile, please contact us on WhatsApp to ask about the product you are looking for.",
    coming_promo: "Promotions and articles are being prepared. For the latest offers, please contact us on WhatsApp.",
    contact_title: "Contact Us on WhatsApp"
  }
};
function ui(key) {
  const l = getLang();
  return (UI[l] && UI[l][key] != null) ? UI[l][key] : (UI.id[key] != null ? UI.id[key] : key);
}
/* Terjemahkan elemen HTML statis ber-atribut data-i18n (teks) / data-i18n-html (HTML) */
function applyI18n(root) {
  root = root || document;
  try { document.documentElement.lang = getLang(); } catch (e) {}
  root.querySelectorAll("[data-i18n]").forEach(el => { el.textContent = ui(el.getAttribute("data-i18n")); });
  root.querySelectorAll("[data-i18n-html]").forEach(el => { el.innerHTML = ui(el.getAttribute("data-i18n-html")); });
}
/* Ganti bahasa lalu render ulang seluruh halaman (tanpa reload) */
function switchLang(l) {
  setLang(l);
  const data = window.SMT_DATA;
  if (typeof mountLayout === "function") mountLayout(data);
  if (typeof window.SMT_RENDER === "function") window.SMT_RENDER(data);
  applyI18n(document);
}

function currentPage() {
  const p = location.pathname.split("/").pop() || "index.html";
  return p === "" ? "index.html" : p;
}

function renderHeader(data) {
  const cur = currentPage();
  const lang = getLang();
  const links = NAV_ITEMS.map(n => {
    const active = n.href.split("#")[0] === cur ? "active" : "";
    return `<a href="${n.href}" class="${active}">${ui(n.key)}</a>`;
  }).join("");

  const icon = (d) => `<svg class="ic" viewBox="0 0 24 24" fill="none" stroke-width="1.8">${d}</svg>`;
  const search = icon(`<circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4"/>`);
  const bag = icon(`<path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>`);

  const langSwitch = `<div class="lang-switch" role="group" aria-label="Bahasa / Language">
      <button type="button" class="${lang === "id" ? "active" : ""}" data-lang="id">ID</button>
      <button type="button" class="${lang === "en" ? "active" : ""}" data-lang="en">EN</button>
    </div>`;

  const el = document.getElementById("site-header");
  if (!el) return;
  el.innerHTML = `
    <header class="site-header">
      <div class="container nav">
        <a href="index.html" class="brand">
          ${safeUrl(data.brand.logo)
            ? `<img class="brand-logo" src="${esc(safeUrl(data.brand.logo))}" alt="${esc(t(data.brand.name))}">`
            : `<span class="logo">${esc(t(data.brand.name))}</span><span class="sub">${esc(t(data.brand.sub))}</span>`}
        </a>
        <nav class="nav-links" id="navLinks">${links}</nav>
        <div class="nav-icons">
          ${langSwitch}${search}${bag}
          <button class="nav-toggle" id="navToggle" aria-label="Menu">
            <svg class="ic" viewBox="0 0 24 24" stroke="#2b1d12" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
          </button>
        </div>
      </div>
    </header>`;
  const nt = document.getElementById("navToggle");
  if (nt) nt.onclick = () => document.getElementById("navLinks").classList.toggle("open");
  el.querySelectorAll(".lang-switch button").forEach(b => b.onclick = () => switchLang(b.dataset.lang));
}

function renderFooter(data) {
  const el = document.getElementById("site-footer");
  if (!el) return;
  const cities = data.stores.map(s => `<a href="stores.html">${esc(t(s.city))}</a>`).join("");
  const wa = waDigits(data.brand && data.brand.whatsapp);
  el.innerHTML = `
    <footer class="site-footer">
      <div class="container footer-grid">
        <div class="footer-brand">
          ${safeUrl(data.brand.logo)
            ? `<img class="footer-logo" src="${esc(safeUrl(data.brand.logo))}" alt="${esc(t(data.brand.name))}">`
            : `<div class="logo">${esc(t(data.brand.name))} <span style="font-size:12px;letter-spacing:4px">${esc(t(data.brand.sub))}</span></div>`}
          <p class="muted" style="max-width:260px;margin-top:12px">${ui("f_tagline")}</p>
        </div>
        <div>
          <h4>${ui("f_explore")}</h4>
          <a href="index.html">${ui("f_home")}</a>
          <a href="about.html">${ui("f_about")}</a>
          <a href="stores.html">${ui("f_stores")}</a>
        </div>
        <div>
          <h4>${ui("f_stores")}</h4>
          ${cities}
        </div>
        <div>
          <h4>${ui("f_contact")}</h4>
          <a href="https://wa.me/${esc(wa)}" target="_blank" rel="noopener noreferrer">WhatsApp: +${esc(wa)}</a>
          <a href="stores.html">${data.stores.length} ${ui("f_locations")}</a>
        </div>
      </div>
      <div class="footer-bottom">© ${new Date().getFullYear()} ${esc(t(data.brand.name))} ${esc(t(data.brand.sub))} — Serba Mulia Group. ${ui("f_rights")}</div>
    </footer>`;
}

/* ---------- Popup "Kontak Kami" (tombol WhatsApp mengambang) ----------
   Muncul di semua halaman. Hanya SATU nomor WA, yaitu nomor brand yang
   bisa diubah admin di menu Pengaturan (data.brand.whatsapp). */
function renderContactWidget(data) {
  const wa = (data.brand && data.brand.whatsapp || "").replace(/[^0-9]/g, "");
  if (!wa) return; // tanpa nomor WA, widget tidak ditampilkan
  const brandName = t(data.brand && data.brand.name) || "VOLARY";
  const greeting = getLang() === "en"
    ? `Hello ${brandName}, I'd like to ask something.`
    : `Halo ${brandName}, saya ingin bertanya.`;
  const waLink = `https://wa.me/${wa}?text=${encodeURIComponent(greeting)}`;
  const waIcon = `<svg viewBox="0 0 32 32" width="26" height="26" fill="currentColor" aria-hidden="true">
      <path d="M16 3C9.4 3 4 8.4 4 15c0 2.1.6 4.1 1.6 5.9L4 29l8.3-1.6c1.7.9 3.6 1.4 5.7 1.4 6.6 0 12-5.4 12-12S22.6 3 16 3zm0 21.8c-1.8 0-3.5-.5-5-1.4l-.4-.2-4.9 1 1-4.8-.2-.4c-1-1.6-1.5-3.4-1.5-5.3C5 9.5 9.9 4.9 16 4.9S27 9.5 27 15.1 22.1 24.8 16 24.8zm6.1-7.4c-.3-.2-2-1-2.3-1.1-.3-.1-.5-.2-.8.2-.2.3-.9 1.1-1.1 1.3-.2.2-.4.2-.7.1-.3-.2-1.4-.5-2.6-1.6-1-.9-1.6-1.9-1.8-2.2-.2-.3 0-.5.1-.7l.5-.6c.2-.2.2-.3.3-.5.1-.2.1-.4 0-.6l-1-2.4c-.3-.6-.5-.5-.7-.5h-.6c-.2 0-.6.1-.9.4-.3.3-1.2 1.1-1.2 2.8s1.2 3.2 1.4 3.5c.2.2 2.4 3.7 5.8 5.1.8.4 1.5.6 2 .7.8.3 1.6.2 2.2.1.7-.1 2-.8 2.3-1.6.3-.8.3-1.5.2-1.6-.1-.2-.3-.3-.6-.4z"/>
    </svg>`;

  let w = document.getElementById("smt-contact");
  if (!w) { w = document.createElement("div"); w.id = "smt-contact"; document.body.appendChild(w); }
  // Ikon bulat mengambang — langsung membuka WhatsApp.
  w.innerHTML = `<a class="contact-fab" href="${waLink}" target="_blank" rel="noopener" title="${ui("contact_title")}" aria-label="${ui("contact_title")}">${waIcon}</a>`;
}

function mountLayout(data) {
  // Data biasanya dikirim oleh smtBoot (dari server). Fallback ke data lokal bila dipanggil tanpa argumen.
  if (!data) data = (typeof loadData === "function") ? loadData() : (typeof SMT_DEFAULT !== "undefined" ? structuredClone(SMT_DEFAULT) : {});
  renderHeader(data);
  renderFooter(data);
  renderContactWidget(data);
  applyI18n(document);
  return data;
}
