/* ============================================================
   SMT JEWELRY — Klien API (penghubung frontend ↔ backend PHP)
   Semua data website kini diambil & disimpan ke server (MySQL),
   bukan lagi ke localStorage. Dipakai oleh halaman publik & admin.
   ============================================================ */

const SMT_API = {
  base: "api/",
  csrf: null, // token keamanan (diisi setelah login / cek sesi)

  async _json(res) {
    let j = null;
    try { j = await res.json(); } catch (e) { j = null; }
    return j;
  },

  /* Header untuk request POST yang mengubah data (JSON + token CSRF) */
  _postHeaders() {
    const h = { "Content-Type": "application/json" };
    if (this.csrf) h["X-CSRF-Token"] = this.csrf;
    return h;
  },

  /* Ambil seluruh konten website */
  async getContent() {
    const res = await fetch(this.base + "content.php", { credentials: "same-origin" });
    if (!res.ok) throw new Error("HTTP " + res.status);
    const j = await res.json();
    return j;
  },

  /* Simpan seluruh konten website (butuh login) */
  async saveContent(data) {
    const res = await fetch(this.base + "content.php", {
      method: "POST",
      credentials: "same-origin",
      headers: this._postHeaders(),
      body: JSON.stringify(data),
    });
    const j = await this._json(res);
    if (!res.ok || !j || !j.ok) {
      const err = new Error((j && j.error) || "Gagal menyimpan (HTTP " + res.status + ")");
      err.status = res.status;
      throw err;
    }
    return j;
  },

  /* Upload gambar base64 → kembalikan { ok, url } */
  async uploadImage(dataUrl) {
    const res = await fetch(this.base + "upload.php", {
      method: "POST",
      credentials: "same-origin",
      headers: this._postHeaders(),
      body: JSON.stringify({ image: dataUrl }),
    });
    const j = await this._json(res);
    if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || "Upload gagal");
    return j;
  },

  async login(password) {
    const res = await fetch(this.base + "login.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ password }),
    });
    const j = (await this._json(res)) || { ok: false };
    if (j && j.ok && j.csrf) this.csrf = j.csrf;
    return j;
  },

  async logout() {
    try {
      await fetch(this.base + "logout.php", {
        method: "POST",
        credentials: "same-origin",
        headers: this.csrf ? { "X-CSRF-Token": this.csrf } : {},
      });
    } catch (e) {}
    this.csrf = null;
  },

  async session() {
    try {
      const res = await fetch(this.base + "session.php", { credentials: "same-origin" });
      const j = (await this._json(res)) || { authed: false };
      if (j && j.csrf) this.csrf = j.csrf;
      return j;
    } catch (e) { return { authed: false }; }
  },

  async setPassword(currentPassword, password) {
    const res = await fetch(this.base + "password.php", {
      method: "POST",
      credentials: "same-origin",
      headers: this._postHeaders(),
      body: JSON.stringify({ current_password: currentPassword, password }),
    });
    const j = await this._json(res);
    if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || "Gagal mengganti password");
    return j;
  },

  /* Riwayat versi konten (M-5) */
  async listHistory() {
    const res = await fetch(this.base + "history.php", { credentials: "same-origin" });
    const j = await this._json(res);
    if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || "Gagal memuat riwayat");
    return j.versions || [];
  },
  async restoreVersion(id) {
    const res = await fetch(this.base + "history.php", {
      method: "POST",
      credentials: "same-origin",
      headers: this._postHeaders(),
      body: JSON.stringify({ action: "restore", id }),
    });
    const j = await this._json(res);
    if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || "Gagal memulihkan versi");
    return j;
  },

  async reset() {
    const res = await fetch(this.base + "reset.php", {
      method: "POST",
      credentials: "same-origin",
      headers: this.csrf ? { "X-CSRF-Token": this.csrf } : {},
    });
    const j = await this._json(res);
    if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || "Gagal reset");
    return j;
  },
};

/* ------------------------------------------------------------
   smtBoot — dipakai oleh halaman publik.
   Mengambil data dari server, memasang header/footer,
   lalu memanggil fungsi render halaman tersebut.
   Bila server tidak aktif, memakai data contoh agar tidak blank.
   ------------------------------------------------------------ */
function smtShowMaintenance() {
  // L-10: jangan tampilkan data contoh (harga/alamat/WA) saat server gagal.
  document.body.innerHTML =
    '<div style="min-height:70vh;display:flex;align-items:center;justify-content:center;text-align:center;padding:32px;font-family:system-ui,sans-serif;color:#2b1d12">' +
      '<div style="max-width:420px">' +
        '<div style="font-size:40px;margin-bottom:8px">🛠️</div>' +
        '<h1 style="font-family:Georgia,serif;font-size:26px;margin:0 0 8px">Sedang Pemeliharaan</h1>' +
        '<p style="color:#6b5a45;line-height:1.6">Situs sedang tidak dapat memuat data. Silakan coba beberapa saat lagi.</p>' +
      '</div>' +
    '</div>';
}

async function smtBoot(renderFn) {
  let d;
  try {
    d = await SMT_API.getContent();
  } catch (e) {
    console.warn("Gagal memuat data dari server.", e);
    smtShowMaintenance();
    return;
  }
  const fallback = (typeof SMT_DEFAULT !== "undefined") ? structuredClone(SMT_DEFAULT) : {};
  const data = Object.assign(fallback, d || {});
  window.SMT_DATA = data;
  window.SMT_RENDER = (typeof renderFn === "function") ? renderFn : null; // dipakai saat ganti bahasa
  if (typeof mountLayout === "function") mountLayout(data);
  if (typeof renderFn === "function") renderFn(data);
}

/* ------------------------------------------------------------
   Dispatcher boot halaman publik (M-2): menggantikan
   <script>smtBoot(...)</script> inline agar CSP bisa memakai
   script-src 'self' tanpa 'unsafe-inline'. Halaman publik cukup
   menaruh atribut data-boot pada <body>, mis:
     <body data-boot="renderHome">   → smtBoot(renderHome)
     <body data-boot="">             → smtBoot()  (halaman "coming soon")
   ------------------------------------------------------------ */
document.addEventListener("DOMContentLoaded", () => {
  const body = document.body;
  if (!body || !body.hasAttribute("data-boot")) return;
  const name = body.getAttribute("data-boot");
  const fn = (name && typeof window[name] === "function") ? window[name] : null;
  smtBoot(fn);
});
