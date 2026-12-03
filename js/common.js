/* ============================================================
   SMT JEWELRY — Header & Footer bersama untuk semua halaman
   ============================================================ */

const NAV_ITEMS = [
  { label: "Home", href: "index.html" },
  // { label: "Collection", href: "collection.html" }, // DI-HOLD sementara — aktifkan lagi dengan menghapus komentar ini
  { label: "About", href: "about.html" },
  { label: "Stores", href: "stores.html" }
  // { label: "Promotion", href: "promotion.html" },        // DI-HOLD sementara
  // { label: "Journal", href: "promotion.html#journal" }   // DI-HOLD sementara
];

function currentPage() {
  const p = location.pathname.split("/").pop() || "index.html";
  return p === "" ? "index.html" : p;
}

function renderHeader(data) {
  const cur = currentPage();
  const links = NAV_ITEMS.map(n => {
    const active = n.href.split("#")[0] === cur ? "active" : "";
    return `<a href="${n.href}" class="${active}">${n.label}</a>`;
  }).join("");

  const icon = (d) => `<svg class="ic" viewBox="0 0 24 24" fill="none" stroke-width="1.8">${d}</svg>`;
  const search = icon(`<circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4"/>`);
  const bag = icon(`<path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>`);

  const el = document.getElementById("site-header");
  if (!el) return;
  el.innerHTML = `
    <header class="site-header">
      <div class="container nav">
        <a href="index.html" class="brand">
          ${data.brand.logo
            ? `<img class="brand-logo" src="${data.brand.logo}" alt="${data.brand.name}">`
            : `<span class="logo">${data.brand.name}</span><span class="sub">${data.brand.sub}</span>`}
        </a>
        <nav class="nav-links" id="navLinks">${links}</nav>
        <div class="nav-icons">
          ${search}${bag}
          <button class="nav-toggle" id="navToggle" aria-label="Menu">
            <svg class="ic" viewBox="0 0 24 24" stroke="#2b1d12" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
          </button>
        </div>
      </div>
    </header>`;
  const t = document.getElementById("navToggle");
  if (t) t.onclick = () => document.getElementById("navLinks").classList.toggle("open");
}

function renderFooter(data) {
  const el = document.getElementById("site-footer");
  if (!el) return;
  const cities = data.stores.map(s => `<a href="stores.html">${s.city}</a>`).join("");
  el.innerHTML = `
    <footer class="site-footer">
      <div class="container footer-grid">
        <div class="footer-brand">
          ${data.brand.logo
            ? `<img class="footer-logo" src="${data.brand.logo}" alt="${data.brand.name}">`
            : `<div class="logo">${data.brand.name} <span style="font-size:12px;letter-spacing:4px">${data.brand.sub}</span></div>`}
          <p class="muted" style="max-width:260px;margin-top:12px">Timeless elegance for every special moment. Jewelry &amp; logam mulia pilihan dari Serba Mulia Group.</p>
        </div>
        <div>
          <h4>Explore</h4>
          <a href="index.html">Home</a>
          <a href="about.html">About Us</a>
          <a href="stores.html">Stores</a>
        </div>
        <div>
          <h4>Stores</h4>
          ${cities}
        </div>
        <div>
          <h4>Contact</h4>
          <a href="https://wa.me/${data.brand.whatsapp}" target="_blank">WhatsApp: +${data.brand.whatsapp}</a>
          <a href="stores.html">5 Store Locations</a>
        </div>
      </div>
      <div class="footer-bottom">© ${new Date().getFullYear()} ${data.brand.name} ${data.brand.sub} — Serba Mulia Group. All rights reserved.</div>
    </footer>`;
}

/* ---------- Popup "Kontak Kami" (tombol WhatsApp mengambang) ----------
   Muncul di semua halaman. Hanya SATU nomor WA, yaitu nomor brand yang
   bisa diubah admin di menu Pengaturan (data.brand.whatsapp). */
function renderContactWidget(data) {
  const wa = (data.brand && data.brand.whatsapp || "").replace(/[^0-9]/g, "");
  if (!wa) return; // tanpa nomor WA, widget tidak ditampilkan
  const brandName = (data.brand && data.brand.name) || "VOLARY";
  const greeting = `Halo ${brandName}, saya ingin bertanya.`;
  const waLink = `https://wa.me/${wa}?text=${encodeURIComponent(greeting)}`;
  const waIcon = `<svg viewBox="0 0 32 32" width="26" height="26" fill="currentColor" aria-hidden="true">
      <path d="M16 3C9.4 3 4 8.4 4 15c0 2.1.6 4.1 1.6 5.9L4 29l8.3-1.6c1.7.9 3.6 1.4 5.7 1.4 6.6 0 12-5.4 12-12S22.6 3 16 3zm0 21.8c-1.8 0-3.5-.5-5-1.4l-.4-.2-4.9 1 1-4.8-.2-.4c-1-1.6-1.5-3.4-1.5-5.3C5 9.5 9.9 4.9 16 4.9S27 9.5 27 15.1 22.1 24.8 16 24.8zm6.1-7.4c-.3-.2-2-1-2.3-1.1-.3-.1-.5-.2-.8.2-.2.3-.9 1.1-1.1 1.3-.2.2-.4.2-.7.1-.3-.2-1.4-.5-2.6-1.6-1-.9-1.6-1.9-1.8-2.2-.2-.3 0-.5.1-.7l.5-.6c.2-.2.2-.3.3-.5.1-.2.1-.4 0-.6l-1-2.4c-.3-.6-.5-.5-.7-.5h-.6c-.2 0-.6.1-.9.4-.3.3-1.2 1.1-1.2 2.8s1.2 3.2 1.4 3.5c.2.2 2.4 3.7 5.8 5.1.8.4 1.5.6 2 .7.8.3 1.6.2 2.2.1.7-.1 2-.8 2.3-1.6.3-.8.3-1.5.2-1.6-.1-.2-.3-.3-.6-.4z"/>
    </svg>`;

  let w = document.getElementById("smt-contact");
  if (!w) { w = document.createElement("div"); w.id = "smt-contact"; document.body.appendChild(w); }
  // Ikon bulat mengambang — langsung membuka WhatsApp.
  w.innerHTML = `<a class="contact-fab" href="${waLink}" target="_blank" rel="noopener" title="Hubungi Kami via WhatsApp" aria-label="Hubungi Kami via WhatsApp">${waIcon}</a>`;
}

function mountLayout(data) {
  // Data biasanya dikirim oleh smtBoot (dari server). Fallback ke data lokal bila dipanggil tanpa argumen.
  if (!data) data = (typeof loadData === "function") ? loadData() : (typeof SMT_DEFAULT !== "undefined" ? structuredClone(SMT_DEFAULT) : {});
  renderHeader(data);
  renderFooter(data);
  renderContactWidget(data);
  return data;
}
