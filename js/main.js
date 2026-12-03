/* ============================================================
   SMT JEWELRY — Render halaman publik
   ============================================================ */

const TONES = ["#ece1cd", "#e7dcc9", "#efe7d8", "#e3d6bd"];
const tone = i => TONES[i % TONES.length];

/* ---------------- Homepage ---------------- */
function renderHome(data) {
  const h = data.hero;
  let imgs = heroImages(h);
  if (!imgs.length) imgs = [ph("VOLARY", "#e7dcc9"), ph("Timeless Elegance", "#ece1cd")];

  document.getElementById("home-hero").innerHTML = `
    <section class="hero">
      <div class="hero-media" id="heroSlides">
        ${imgs.map((src, i) => `<div class="hero-slide ${i === 0 ? "active" : ""}" style="background-image:url('${src}')"></div>`).join("")}
        ${imgs.length > 1 ? `
          <button class="hero-arrow prev" aria-label="Sebelumnya">‹</button>
          <button class="hero-arrow next" aria-label="Berikutnya">›</button>
          <div class="hero-dots">${imgs.map((_, i) => `<button class="${i === 0 ? "active" : ""}" data-i="${i}"></button>`).join("")}</div>
        ` : ""}
      </div>
      <div class="hero-text">
        <div class="hero-text-inner">
          <div class="eyebrow">${h.eyebrow}</div>
          <h1>${h.title}</h1>
          <p class="lead">${h.lead}</p>
          <p class="muted">${h.text}</p>
          <div class="hero-cta">
            <a href="stores.html" class="btn">Lihat Toko Kami →</a>
            <a href="about.html" class="btn btn-outline">Tentang Kami</a>
          </div>
        </div>
      </div>
    </section>`;

  startHeroSlideshow(imgs.length, h.interval || 4000);

  document.getElementById("home-features").innerHTML = `
    <div class="container features">
      ${data.features.map(f => `<div class="feature"><div class="fi">${f.icon}</div><b>${f.title}</b><small>${f.sub}</small></div>`).join("")}
    </div>`;

  // Bagian "Our Collection" (kartu kategori) DI-HOLD sementara — sengaja tidak dirender.
  const catsEl = document.getElementById("home-cats");
  if (catsEl) { catsEl.innerHTML = ""; const sec = catsEl.closest("section"); if (sec) sec.style.display = "none"; }

  const b = data.banner;
  document.getElementById("home-banner").innerHTML = `
    <div class="container">
      <div class="banner">
        <div class="bmedia" style="background-image:url('${imgOf(b.image, 'A Brighter You')}')"></div>
        <div class="btext">
          <h2>${b.title}</h2>
          <p class="muted">${b.text}</p>
        </div>
      </div>
    </div>`;
}

function startHeroSlideshow(count, interval) {
  const root = document.getElementById("heroSlides");
  if (!root || count <= 1) return;
  const slides = root.querySelectorAll(".hero-slide");
  const dots = root.querySelectorAll(".hero-dots button");
  let cur = 0, timer = null;

  function go(n) {
    cur = (n + count) % count;
    slides.forEach((s, i) => s.classList.toggle("active", i === cur));
    dots.forEach((d, i) => d.classList.toggle("active", i === cur));
  }
  function play() { stop(); timer = setInterval(() => go(cur + 1), interval); }
  function stop() { if (timer) clearInterval(timer); }

  dots.forEach(d => d.onclick = () => { go(Number(d.dataset.i)); play(); });
  const prev = root.querySelector(".hero-arrow.prev");
  const next = root.querySelector(".hero-arrow.next");
  if (prev) prev.onclick = () => { go(cur - 1); play(); };
  if (next) next.onclick = () => { go(cur + 1); play(); };
  root.addEventListener("mouseenter", stop);
  root.addEventListener("mouseleave", play);
  play();
}

/* ---------------- Collection ---------------- */
function renderCollection(data) {
  const cats = ["All", ...data.categories.map(c => c.name), "New Collection"];
  const params = new URLSearchParams(location.search);
  let active = params.get("cat") || "All";
  if (!cats.includes(active)) active = "All";

  const filterEl = document.getElementById("col-filters");
  const gridEl = document.getElementById("col-grid");

  function draw() {
    filterEl.innerHTML = cats.map(c => `<button class="chip ${c === active ? "active" : ""}" data-c="${c}">${c}</button>`).join("")
      + `<span style="margin-left:auto" class="chip">Filters ☰</span>`;
    filterEl.querySelectorAll("button.chip").forEach(btn => btn.onclick = () => { active = btn.dataset.c; draw(); });

    const list = data.products.filter(p => active === "All" || active === "New Collection" ? true : p.category === active);
    gridEl.innerHTML = list.length ? list.map((p, i) => productCard(p, i)).join("")
      : `<p class="muted">Belum ada produk pada kategori ini.</p>`;
  }
  draw();
}

function catCards(cats) {
  return cats.map((c, i) => `
    <a class="cat-card" href="collection.html?cat=${encodeURIComponent(c.name)}">
      <div class="cat-thumb" style="background-image:url('${imgOf(c.image, c.name, tone(i))}')"></div>
      <div class="row"><b>${c.name}</b><span>→</span></div>
    </a>`).join("");
}

function productCard(p, i) {
  const t = PRODUCT_TYPES[productType(p)];
  const price = t.showPrice ? `<div class="card-price">${rupiah(p.price)}</div>` : "";
  return `
    <a class="product-card" href="product.html?id=${encodeURIComponent(p.id)}">
      <div class="product-thumb" style="background-image:url('${imgOf(p.image, p.name, tone(i))}')"><span class="fav">♡</span></div>
      <div class="product-body">
        <div class="name">${p.name}</div>
        <div class="pdesc">${p.desc || ""}</div>
        ${price}
      </div>
    </a>`;
}

/* ---------------- Product Detail ---------------- */
function renderProduct(data) {
  const id = new URLSearchParams(location.search).get("id");
  const p = data.products.find(x => x.id === id) || data.products[0];
  const el = document.getElementById("pd-root");
  if (!p) { el.innerHTML = `<p class="muted">Produk tidak ditemukan.</p>`; return; }

  const img = imgOf(p.image, p.name);
  const t = PRODUCT_TYPES[productType(p)];
  const specRows = t.fields.map(f => `<dt>${f.label}</dt><dd>${p[f.key] || "-"}</dd>`).join("");
  const priceHTML = t.showPrice ? `<div class="pd-price">${rupiah(p.price)}</div>` : "";
  const trustHTML = t.trust.map(x => `<div>${x}</div>`).join("");
  el.innerHTML = `
    <div class="pd">
      <div class="pd-gallery">
        <div class="main" style="background-image:url('${img}')"></div>
        <div class="pd-thumbs">
          ${[0,1,2,3].map(() => `<div style="background-image:url('${img}')"></div>`).join("")}
        </div>
      </div>
      <div class="pd-info">
        <div class="eyebrow">${t.label}</div>
        <h1>${p.name}</h1>
        ${priceHTML}
        <p class="muted" style="margin-top:10px">${p.desc || ""}</p>
        <dl class="spec">
          ${specRows}
        </dl>
        <div style="display:flex;gap:12px;align-items:center;margin:14px 0">
          <div class="qty"><button data-q="-1">−</button><span id="qv">1</span><button data-q="1">+</button></div>
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
          <button class="btn" style="flex:1" onclick="alert('Ditambahkan ke keranjang (demo)')">ADD TO CART</button>
          <a class="btn btn-wa" style="flex:1;justify-content:center" target="_blank"
             href="https://wa.me/${data.brand.whatsapp}?text=${encodeURIComponent('Halo VOLARY, saya tertarik dengan ' + p.name + ' (' + p.id + ')')}">CHAT VIA WHATSAPP</a>
        </div>
        <div class="trust">
          ${trustHTML}
        </div>
      </div>
    </div>
    <section class="section">
      <div class="head-row"><h2 style="font-size:28px">You May Also Like</h2></div>
      <div class="product-grid">
        ${(() => {
          const others = data.products.filter(x => x.id !== p.id);
          const same = others.filter(x => productType(x) === productType(p));
          const rest = others.filter(x => productType(x) !== productType(p));
          return [...same, ...rest].slice(0, 4).map((x, i) => productCard(x, i)).join("");
        })()}
      </div>
    </section>`;

  let q = 1;
  el.querySelectorAll(".qty button").forEach(b => b.onclick = () => {
    q = Math.max(1, q + Number(b.dataset.q)); document.getElementById("qv").textContent = q;
  });
}

/* ---------------- About ---------------- */
function renderAbout(data) {
  const a = data.about;
  document.getElementById("about-root").innerHTML = `
    <section class="section">
      <div class="container about-hero">
        <div>
          <div class="eyebrow">${a.eyebrow}</div>
          <h1 style="font-size:48px">${a.title}</h1>
          <p class="muted">${a.text}</p>
          <a href="stores.html" class="btn btn-outline" style="margin-top:10px">OUR VALUES</a>
        </div>
        <div class="media" style="background-image:url('${imgOf(a.image, 'Our Story')}')"></div>
      </div>
    </section>
    <section class="section" style="background:var(--cream-2)">
      <div class="container">
        <div class="section-head"><h2>Our Journey</h2><div class="line"></div></div>
        <div class="timeline">
          ${a.timeline.map(t => `<div class="tl"><div class="year">${t.year}</div><div class="dot"></div><small>${t.label}</small></div>`).join("")}
        </div>
      </div>
    </section>
    <section class="section">
      <div class="container center">
        <p class="quote">“${a.quote}”</p>
        <p class="eyebrow" style="margin-top:14px">— ${data.brand.name}</p>
      </div>
    </section>`;
}

/* ---------------- Stores ---------------- */
function renderStores(data) {
  const cities = ["All Locations", ...data.stores.map(s => s.city)];
  let active = "All Locations";
  const root = document.getElementById("stores-root");

  function draw() {
    const list = data.stores.filter(s => active === "All Locations" || s.city === active);
    root.innerHTML = `
      <div class="filters">${cities.map(c => `<button class="chip ${c === active ? "active" : ""}" data-c="${c}">${c}</button>`).join("")}</div>
      <div class="stores">
        <div class="store-list">
          ${list.map((s, i) => `
            <div class="store-item">
              <div class="simg" style="background-image:url('${imgOf(s.image, s.city, tone(i))}')"></div>
              <div>
                <h4>📍 ${s.name}</h4>
                <div class="muted" style="font-size:13px">${s.address}</div>
                <div class="muted" style="font-size:13px">${s.hours}</div>
                <div class="acts">
                  <a class="btn btn-ghost btn-sm" target="_blank" href="${s.maps || ('https://www.google.com/maps/search/' + encodeURIComponent(s.name + ' ' + s.address))}">View on Maps</a>
                </div>
              </div>
            </div>`).join("")}
        </div>
        <div class="map-box">
          <div>
            <div style="font-family:var(--font-serif);font-size:26px;color:var(--gold-dark)">${data.stores.length} Store Locations</div>
            <p class="muted">Across Indonesia</p>
            <p class="muted" style="font-size:13px">${data.stores.map(s => s.city).join(" · ")}</p>
          </div>
        </div>
      </div>`;
    root.querySelectorAll(".filters .chip").forEach(b => b.onclick = () => { active = b.dataset.c; draw(); });
  }
  draw();
}

/* ---------------- Promotion & Journal ---------------- */
function renderPromotion(data) {
  const ph2 = data.promoHero;
  document.getElementById("promo-root").innerHTML = `
    <section class="section">
      <div class="container">
        <div class="promo-hero">
          <div class="ptext">
            <div class="eyebrow">Special Offer</div>
            <h2 style="font-size:34px">${ph2.title}</h2>
            <div class="muted">${ph2.note}</div>
            <div class="big">${ph2.big}</div>
            <div class="muted">${ph2.sub}</div>
            <a href="collection.html" class="btn" style="margin-top:14px">${ph2.cta} →</a>
          </div>
          <div class="hero-media" style="min-height:280px;background-image:url('${imgOf(ph2.image, 'Special Offer')}')"></div>
        </div>
      </div>
    </section>
    <section class="section" style="padding-top:0">
      <div class="container">
        <div class="head-row"><h2 style="font-size:28px">Latest Promotion</h2><a href="#">See All</a></div>
        <div class="card-3">
          ${data.promotions.map((p, i) => infoCard(p, i)).join("")}
        </div>
      </div>
    </section>
    <section class="section" id="journal" style="padding-top:0">
      <div class="container">
        <div class="head-row"><h2 style="font-size:28px">Journal / Inspiration</h2><a href="#">See All</a></div>
        <div class="card-3">
          ${data.journal.map((j, i) => infoCard(j, i)).join("")}
        </div>
      </div>
    </section>`;
}
function infoCard(x, i) {
  return `
    <div class="info-card">
      <div class="im" style="background-image:url('${imgOf(x.image, x.title, tone(i))}')"></div>
      <div class="ib">
        <b>${x.title}</b>
        <div style="margin-top:6px">${x.text ? '<div class="muted" style="font-size:14px">' + x.text + '</div>' : ''}</div>
        ${x.date ? `<small>${x.date}</small>` : ''}
      </div>
    </div>`;
}
