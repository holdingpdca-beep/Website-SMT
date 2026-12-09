/* ============================================================
   SMT JEWELRY — Data & Storage
   Semua konten website disimpan di localStorage browser.
   Admin dapat mengubahnya lewat halaman admin.html
   ============================================================ */

const SMT_KEY = "smt_jewelry_data_v1";
const SMT_AUTH = "smt_admin_logged_in";

/* ============================================================
   DWIBAHASA (Indonesia / English)
   ------------------------------------------------------------
   - getLang()/setLang(): bahasa aktif, tersimpan di localStorage.
   - t(v): ambil teks sesuai bahasa. Nilai bisa berupa:
       • teks biasa (data lama)         -> dipakai apa adanya
       • objek { id: "...", en: "..." } -> dipilih sesuai bahasa
     Jadi AMAN untuk data lama: teks yang belum diterjemahkan
     tetap tampil (tidak hilang).
   ============================================================ */
const SMT_LANG_KEY = "smt_lang";
function getLang() { try { return localStorage.getItem(SMT_LANG_KEY) || "id"; } catch (e) { return "id"; } }
function setLang(l) { try { localStorage.setItem(SMT_LANG_KEY, l === "en" ? "en" : "id"); } catch (e) {} }
function t(v, lang) {
  lang = lang || getLang();
  if (v && typeof v === "object" && !Array.isArray(v)) {
    return v[lang] ?? v.id ?? v.en ?? "";
  }
  return (v == null) ? "" : v;
}

/* ============================================================
   KEAMANAN OUTPUT (anti-XSS) — WAJIB dipakai setiap kali
   memasukkan nilai dari database/admin ke dalam HTML.
   ------------------------------------------------------------
   - esc(s)     : amankan teks biasa (nama produk, judul, dll)
   - safeUrl(u) : hanya izinkan URL gambar/link yang aman
   - cssUrl(u)  : aman dipakai di style="background-image:url('...')"
   - waDigits(v): nomor WhatsApp hanya angka
   ============================================================ */
function esc(s) {
  return String(s == null ? "" : s).replace(/[&<>"']/g, c => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
  }[c]));
}
function safeUrl(u) {
  u = String(u == null ? "" : u).trim();
  return /^(https?:\/\/|uploads\/|assets\/|foto\/|logo-volary\.png|data:image\/)/i.test(u) ? u : "";
}
function cssUrl(u) {
  // netralkan karakter yang bisa keluar dari url('...') di dalam atribut style
  return safeUrl(u).replace(/[()'"\\\s]/g, encodeURIComponent);
}
function waDigits(v) {
  return String(v == null ? "" : v).replace(/\D/g, "");
}

/* Placeholder gambar (SVG) — dipakai bila admin belum mengisi URL gambar */
function ph(label, tone) {
  tone = tone || "#e7dcc9";
  const svg = `<svg xmlns='http://www.w3.org/2000/svg' width='600' height='600'>
    <rect width='100%' height='100%' fill='${tone}'/>
    <circle cx='300' cy='250' r='90' fill='none' stroke='#c2a24d' stroke-width='6'/>
    <circle cx='300' cy='250' r='30' fill='#dcc384'/>
    <text x='50%' y='82%' font-family='Georgia' font-size='34' fill='#9c7c2c' text-anchor='middle'>${label}</text>
  </svg>`;
  return "data:image/svg+xml;utf8," + encodeURIComponent(svg);
}

/* ---------- Data default (dipakai saat pertama kali) ---------- */
const SMT_DEFAULT = {
  brand: { name: "VOLARY", sub: "PT SERBA MAS TENTRAM", logo: "logo-volary.png", whatsapp: "628123456789" },
  hero: {
    eyebrow: "VOLARY",
    title: "Timeless Elegance",
    lead: "For Every Special Moment",
    text: "More than jewelry, a symbol of your story.",
    cta: "EXPLORE COLLECTION",
    images: [],
    interval: 4000
  },
  features: [
    { icon: "💎", title: "Jewelry & Logam Mulia", sub: "Berkualitas & Bersertifikat" },
    { icon: "📍", title: "5 Store", sub: "Locations" },
    { icon: "🤝", title: "Trusted", sub: "by Customers" }
  ],
  categories: [
    { name: "Perhiasan", image: "", group: "jewelry" },
    { name: "Logam Mulia", image: "", group: "jewelry" }
  ],
  banner: {
    title: "A Brighter You",
    text: "JEWELRY THAT COMPLETES YOUR STORY",
    cta: "DISCOVER NOW",
    image: ""
  },
  products: [
    { id: "SMT-R001", name: "Classic Diamond Ring", category: "Perhiasan", price: 8500000, image: "", material: "18K Gold", stone: "Natural Diamond", color: "Rose Gold / White Gold / Yellow Gold", size: "Available in all sizes", desc: "A timeless diamond ring with elegant design, perfect for life's most meaningful moments." },
    { id: "SMT-N015", name: "Luminous Necklace", category: "Perhiasan", price: 6750000, image: "", material: "18K Gold", stone: "Natural Diamond", color: "White Gold", size: "45 cm", desc: "Kalung elegan dengan liontin berkilau untuk setiap momen istimewa." },
    { id: "SMT-E022", name: "Bloom Earrings", category: "Perhiasan", price: 4200000, image: "", material: "18K Gold", stone: "Natural Diamond", color: "Yellow Gold", size: "One size", desc: "Anting berbentuk bunga yang anggun dan mewah." },
    { id: "SMT-B010", name: "Elegant Bracelet", category: "Perhiasan", price: 5900000, image: "", material: "18K Gold", stone: "Natural Diamond", color: "Rose Gold", size: "17 cm", desc: "Gelang klasik dengan taburan berlian sepanjang lingkar." },
    { id: "SMT-R017", name: "Infinity Ring", category: "Perhiasan", price: 7250000, image: "", material: "18K Gold", stone: "Natural Diamond", color: "Yellow Gold", size: "Available in all sizes", desc: "Cincin bermotif infinity, simbol cinta yang abadi." },
    { id: "SMT-N021", name: "Gold Necklace", category: "Perhiasan", price: 6100000, image: "", material: "18K Gold", stone: "Solitaire Diamond", color: "White Gold", size: "42 cm", desc: "Kalung emas dengan liontin solitaire yang menawan." },

    /* --- Logam Mulia --- */
    { id: "SMT-LM005", name: "Emas Batangan 5 gram", category: "Logam Mulia", type: "logam", price: 5850000, image: "", karat: "24K (99,99%)", weight: "5 gram", certificate: "Sertifikat Resmi", packaging: "Press CertiCard", desc: "Logam mulia emas batangan 5 gram bersertifikat, cocok untuk investasi." },
    { id: "SMT-LM010", name: "Emas Batangan 10 gram", category: "Logam Mulia", type: "logam", price: 11600000, image: "", karat: "24K (99,99%)", weight: "10 gram", certificate: "Sertifikat Resmi", packaging: "Press CertiCard", desc: "Emas batangan 10 gram bersertifikat, nilai investasi yang stabil." }
  ],
  promotions: [
    { title: "Wedding Season", text: "Special Discount 20%", date: "1 - 30 September 2026", image: "" },
    { title: "Member Exclusive", text: "Get Special Offer Just for You", date: "", image: "" },
    { title: "New Collection", text: "Shine in Every Moment", date: "", image: "" }
  ],
  promoHero: { title: "Special Moments Special Offer", big: "30%", note: "DISC UP TO", sub: "for Selected Collections", cta: "SHOP NOW", image: "" },
  journal: [
    { title: "How to Choose the Right Ring", date: "15 September 2026", image: "" },
    { title: "Jewelry Care Guide", date: "12 September 2026", image: "" },
    { title: "Gift Guide for Special Moments", date: "5 September 2026", image: "" }
  ],
  stores: [
    { name: "VOLARY Jakarta", address: "Jl. Sudirman No. 123, Jakarta Pusat", hours: "Mon - Sun : 10.00 - 21.00", city: "Jakarta", maps: "", image: "" },
    { name: "VOLARY Tangerang", address: "Jl. Serpong Raya No. 45, Tangerang", hours: "Mon - Sun : 10.00 - 21.00", city: "Tangerang", maps: "", image: "" },
    { name: "VOLARY Bekasi", address: "Jl. Ahmad Yani No. 88, Bekasi", hours: "Mon - Sun : 10.00 - 21.00", city: "Bekasi", maps: "", image: "" },
    { name: "VOLARY Depok", address: "Jl. Margonda Raya No. 12, Depok", hours: "Mon - Sun : 10.00 - 21.00", city: "Depok", maps: "", image: "" },
    { name: "VOLARY Bogor", address: "Jl. Pajajaran No. 77, Bogor", hours: "Mon - Sun : 10.00 - 21.00", city: "Bogor", maps: "", image: "" }
  ],
  about: {
    eyebrow: "OUR STORY",
    title: "More Than Jewelry, A Journey of Trust",
    text: "VOLARY was founded with a simple belief — that every piece carries a story. From a single store to a growing network of 5 locations, we now serve two trusted lines: fine jewelry and certified precious metals (logam mulia) — each teruji, bersertifikat, and ready to bring value to your everyday moments.",
    image: "",
    quote: "Every moment is precious, and so are you.",
    timeline: [
      { year: "2022", label: "VOLARY Founded" },
      { year: "2023", label: "Opened First Branch" },
      { year: "2024", label: "Expanded to More Locations" },
      { year: "2025", label: "Reached 3 Branches" },
      { year: "2026", label: "Now in 5 Branches" }
    ]
  },
  settings: { adminPassword: "" } /* password admin TIDAK disimpan di sini — diverifikasi di server */
};

/* ---------- Storage helpers ---------- */
function loadData() {
  try {
    const raw = localStorage.getItem(SMT_KEY);
    if (!raw) return structuredClone(SMT_DEFAULT);
    const data = JSON.parse(raw);
    return Object.assign(structuredClone(SMT_DEFAULT), data); // merge agar field baru tetap ada
  } catch (e) {
    return structuredClone(SMT_DEFAULT);
  }
}
function saveData(data) {
  try { localStorage.setItem(SMT_KEY, JSON.stringify(data)); return true; }
  catch (e) { return false; } // biasanya karena penyimpanan penuh (gambar terlalu besar/banyak)
}
function resetData() { localStorage.removeItem(SMT_KEY); }

/* Ambil daftar gambar hero (mendukung data lama yang masih pakai satu 'image') */
function heroImages(h) {
  if (h.images && h.images.length) return h.images;
  if (h.image) return [h.image];
  return [];
}

/* Baca file gambar dari admin, perkecil ukurannya, lalu kembalikan data URL (base64) */
function resizeImageFile(file, maxW, quality, cb) {
  const reader = new FileReader();
  reader.onload = e => {
    const img = new Image();
    img.onload = () => {
      const scale = Math.min(1, maxW / img.width);
      const w = Math.round(img.width * scale), h = Math.round(img.height * scale);
      const c = document.createElement("canvas");
      c.width = w; c.height = h;
      c.getContext("2d").drawImage(img, 0, 0, w, h);
      try { cb(c.toDataURL("image/jpeg", quality)); } catch (err) { cb(null); }
    };
    img.onerror = () => cb(null);
    img.src = e.target.result;
  };
  reader.onerror = () => cb(null);
  reader.readAsDataURL(file);
}

function rupiah(n) {
  n = Number(n) || 0;
  return "Rp " + n.toLocaleString("id-ID");
}
function imgOf(url, label, tone) { return (url && url.trim()) ? url.trim() : ph(label || "SMT", tone); }

/* ---------- Tipe produk (Jewelry / Logam Mulia / Elektronik) ----------
   Menentukan label spesifikasi, badge kepercayaan, dan apakah harga ditampilkan. */
const PRODUCT_TYPES = {
  jewelry: {
    label: "Jewelry",
    fields: [
      { key: "material", label: "Material" },
      { key: "stone", label: "Main Stone" },
      { key: "color", label: "Color" },
      { key: "size", label: "Size" }
    ],
    trust: ["💎 Certified", "🚚 Secure Shipping", "🛡️ 100% Authentic"],
    showPrice: false
  },
  logam: {
    label: "Logam Mulia",
    fields: [
      { key: "karat", label: "Kadar" },
      { key: "weight", label: "Berat" },
      { key: "certificate", label: "Sertifikat" },
      { key: "packaging", label: "Kemasan" }
    ],
    trust: ["🏅 Bersertifikat", "🔁 Buyback", "🛡️ 100% Asli"],
    showPrice: false
  },
  electronics: {
    label: "Elektronik Second",
    fields: [
      { key: "condition", label: "Kondisi" },
      { key: "completeness", label: "Kelengkapan" },
      { key: "warranty", label: "Garansi" },
      { key: "specs", label: "Spesifikasi" }
    ],
    trust: ["✅ Unit Teruji", "🔁 Tukar Tambah", "🛡️ Garansi Toko"],
    showPrice: false
  }
};
/* Tipe produk yang valid (produk lama tanpa 'type' dianggap jewelry). */
function productType(p) { return (p && PRODUCT_TYPES[p.type]) ? p.type : "jewelry"; }
function catGroup(c) { return (c && c.group) ? c.group : "jewelry"; }
