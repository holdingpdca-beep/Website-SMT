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

  async setPassword(password) {
    const res = await fetch(this.base + "password.php", {
      method: "POST",
      credentials: "same-origin",
      headers: this._postHeaders(),
      body: JSON.stringify({ password }),
    });
    const j = await this._json(res);
    if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || "Gagal mengganti password");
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
async function smtBoot(renderFn) {
  const fallback = (typeof SMT_DEFAULT !== "undefined") ? structuredClone(SMT_DEFAULT) : {};
  let data = fallback;
  try {
    const d = await SMT_API.getContent();
    data = Object.assign(fallback, d || {});
  } catch (e) {
    console.warn("Tidak bisa memuat data dari server — memakai data contoh. Pastikan XAMPP (Apache + MySQL) menyala.", e);
  }
  window.SMT_DATA = data;
  window.SMT_RENDER = (typeof renderFn === "function") ? renderFn : null; // dipakai saat ganti bahasa
  if (typeof mountLayout === "function") mountLayout(data);
  if (typeof renderFn === "function") renderFn(data);
}
