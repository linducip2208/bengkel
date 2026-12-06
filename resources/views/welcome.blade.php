@php
    $product = config('product');
    $brand = 'Bengkel Paten';
    $tagline = 'Workshop Management System';
    $waMessage = 'Halo, saya tertarik dengan '.$brand.'. Boleh minta informasi, demo, dan penawaran?';
    $waLink = 'https://wa.me/'.$product['whatsapp'].'?text='.urlencode($waMessage);
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $brand }} | {{ $tagline }}</title>
    <meta name="description" content="Software manajemen bengkel terpadu untuk meningkatkan produktivitas, transparansi layanan, dan kepuasan pelanggan. Booking, servis, inventory, POS, akuntansi, multi-cabang, portal pelanggan.">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:title" content="{{ $brand }} | {{ $tagline }}">
    <meta property="og:description" content="Kelola bengkel lebih profesional — booking hingga laporan keuangan dalam satu platform.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('marketing/screens/dashboard.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root{--navy:#0f2b4d;--navy2:#123a68;--blue:#1f6feb;--blue2:#1559c7;--ink:#16283c;--muted:#5b6b7f;--line:#e2eaf3;--bg:#f5f8fc;--card:#fff;--green:#16a34a}
        *{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--bg);color:var(--ink);font-family:'Inter',system-ui,sans-serif;line-height:1.6;-webkit-font-smoothing:antialiased}
        .wrap{max-width:1200px;margin:auto;padding:0 24px}
        /* NAV */
        .nav{position:sticky;top:0;z-index:40;background:rgba(255,255,255,.95);border-bottom:1px solid var(--line);backdrop-filter:blur(10px)}
        .nav-in{display:flex;align-items:center;justify-content:space-between;padding:14px 0;gap:16px}
        .brand{display:flex;align-items:center;gap:10px;text-decoration:none;color:var(--navy)}
        .brand .gear{display:grid;place-items:center;width:38px;height:38px;border-radius:50%;background:var(--blue);color:#fff;font-size:20px;font-weight:800}
        .brand b{display:block;font-size:17px;line-height:1.1}.brand small{display:block;font-size:10.5px;color:var(--muted);font-weight:500}
        .nav-links{display:flex;align-items:center;gap:26px}.nav-links a{color:#33475f;font-size:14px;font-weight:500;text-decoration:none}.nav-links a.active,.nav-links a:hover{color:var(--blue)}
        .nav-links a.active{border-bottom:2px solid var(--blue);padding-bottom:2px}
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:12px 22px;border-radius:999px;text-decoration:none;font-size:14.5px;font-weight:700;border:1px solid transparent;cursor:pointer;transition:.2s}
        .btn-outline{background:#fff;border-color:var(--blue);color:var(--blue)}.btn-outline:hover{background:#eef4ff}
        .btn-solid{background:var(--blue);color:#fff;box-shadow:0 8px 20px rgba(31,111,235,.28)}.btn-solid:hover{background:var(--blue2);transform:translateY(-1px)}
        .btn-white{background:#fff;color:var(--blue)}.btn-nav{padding:9px 20px;min-height:40px}
        /* HERO */
        .hero{background:linear-gradient(120deg,#eaf1fa 0%,#f7fafd 55%,#e8eff9 100%);border-bottom:1px solid var(--line);overflow:hidden}
        .hero-grid{display:grid;grid-template-columns:1fr 1.1fr;gap:48px;align-items:center;padding:64px 0 54px}
        .hero h1{margin:0 0 16px;font-size:clamp(2rem,4vw,3.1rem);line-height:1.12;letter-spacing:-.02em;color:var(--navy);font-weight:800}
        .hero h1 .hl{color:var(--blue)}
        .hero p.sub{margin:0 0 26px;color:#3d5268;font-size:16.5px;max-width:520px}
        .hero-cta{display:flex;gap:14px;flex-wrap:wrap;margin-bottom:22px}
        .ticks{display:flex;gap:18px;flex-wrap:wrap;font-size:13px;color:#33475f;font-weight:600}.ticks i{color:var(--blue);font-style:normal;margin-right:6px}
        /* dashboard mock */
        .dash-wrap{position:relative}
        .hero-photo{border-radius:18px;overflow:hidden;border:1px solid var(--line);box-shadow:0 30px 70px rgba(15,43,77,.18)}
        .hero-photo img,.hero-photo video{display:block;width:100%;height:340px;object-fit:cover}
        .dash-bg{display:none}
        .dash{position:relative;background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 30px 70px rgba(15,43,77,.18);overflow:hidden;margin:-110px 0 0 auto;width:92%}
        .dash-top{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--line)}
        .dash-top .who{display:flex;align-items:center;gap:10px;font-weight:800;color:var(--navy);font-size:15px}
        .dash-top .who .gear{display:grid;place-items:center;width:30px;height:30px;border-radius:50%;background:var(--navy);color:#fff;font-size:15px}
        .dash-body{display:grid;grid-template-columns:150px 1fr;min-height:300px}
        .side{background:var(--navy);color:#c9d8ec;padding:16px 12px;font-size:12.5px;display:flex;flex-direction:column;gap:4px}
        .side a{padding:8px 10px;border-radius:8px;color:#c9d8ec;text-decoration:none}.side a.on{background:rgba(255,255,255,.14);color:#fff;font-weight:700}
        .main{padding:16px 18px}
        .stat-row{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:12px}
        .stat{border:1px solid var(--line);border-radius:10px;padding:10px 12px;background:#fbfdff}.stat small{color:var(--muted);font-size:11px}.stat b{display:block;font-size:18px;color:var(--navy)}.stat em{font-style:normal;font-size:11px;color:var(--green);font-weight:700}
        .chart{border:1px solid var(--line);border-radius:10px;padding:12px;background:#fff}.chart .row{display:flex;justify-content:space-between;align-items:center;font-size:12px;font-weight:700;color:var(--navy);margin-bottom:8px}
        .chart svg{width:100%;height:110px;display:block}
        /* trust strip */
        .trust{background:#fff;border:1px solid var(--line);border-radius:14px;margin-top:-26px;position:relative;z-index:5;box-shadow:0 12px 30px rgba(15,43,77,.07)}
        .trust-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;padding:18px 22px}
        .trust-item{display:flex;gap:12px;align-items:center}.trust-item .ic{font-size:24px}.trust-item b{display:block;font-size:13.5px;color:var(--navy)}.trust-item small{color:var(--muted);font-size:12px}
        /* platform */
        .plat{display:grid;grid-template-columns:1fr 1.2fr;gap:44px;align-items:center;padding:70px 0 10px}
        .kicker{display:flex;align-items:center;gap:10px;color:var(--blue);font-weight:800;font-size:13px;letter-spacing:.02em}.kicker::before{content:'';width:26px;height:4px;border-radius:4px;background:var(--blue);display:inline-block}
        .plat h2,.sec-h{margin:12px 0 10px;color:var(--navy);font-size:clamp(1.5rem,2.6vw,2.1rem);line-height:1.2;font-weight:800}
        .plat p,.sec-sub{color:var(--muted);margin:0 0 20px}
        .shop{border-radius:18px;overflow:hidden;border:1px solid var(--line);box-shadow:0 24px 60px rgba(15,43,77,.14);min-height:300px;position:relative;background:#0e2745}
        .shop img{display:block;width:100%;height:100%;min-height:300px;object-fit:cover}
        .shop .sign{position:absolute;top:22px;left:0;right:0;text-align:center;color:#fff;font-weight:800;font-size:24px;letter-spacing:.02em;text-shadow:0 2px 12px rgba(0,0,0,.5)}
        /* features */
        .sec{padding:56px 0 8px}
        .grid8{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}
        .fcard{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px;transition:.2s}.fcard:hover{transform:translateY(-4px);box-shadow:0 16px 34px rgba(15,43,77,.1)}
        .fcard .fi{font-size:26px;display:block;margin-bottom:10px}.fcard b{color:var(--navy);font-size:14.5px;display:block;margin-bottom:6px}.fcard p{margin:0;color:var(--muted);font-size:13px}
        /* stats band */
        .band{background:linear-gradient(100deg,#0e2745,#174a85);border-radius:16px;color:#fff;margin:44px 0 8px;overflow:hidden}
        .band-grid{display:grid;grid-template-columns:1.3fr 1fr 1fr 1fr;align-items:center;gap:10px;padding:26px 30px}
        .band h3{margin:0;font-size:19px;line-height:1.35}.band .cell{text-align:center;border-left:1px solid rgba(255,255,255,.22);padding:6px 10px}.band .cell b{font-size:24px;display:flex;align-items:center;justify-content:center;gap:8px}.band .cell small{opacity:.85;font-size:12.5px}
        /* testimonial */
        .testi{display:grid;grid-template-columns:1fr 1.4fr;gap:36px;align-items:start;padding:40px 0 10px}
        .tcard{background:#fff;border:1px solid var(--line);border-radius:14px;padding:22px;box-shadow:0 10px 28px rgba(15,43,77,.06)}
        .tcard .th{display:flex;gap:14px;align-items:center;margin-bottom:10px}.avatar{width:56px;height:56px;border-radius:50%;overflow:hidden;background:#e7eef6;display:grid;place-items:center;color:var(--navy);font-weight:800;font-size:22px;flex:none}.avatar img{width:100%;height:100%;object-fit:cover}
        .stars{color:#f5a623;letter-spacing:2px;font-size:15px}
        .pager{display:flex;gap:8px;justify-content:flex-end}.pager button{width:34px;height:34px;border-radius:50%;border:1px solid var(--line);background:#fff;cursor:pointer}
        /* CTA */
        .cta{background:linear-gradient(100deg,#0e2745,#1c4f8c 70%,#2f6db3);border-radius:18px;color:#fff;display:grid;grid-template-columns:70px 1fr auto;gap:18px;align-items:center;padding:30px 34px;margin:36px 0 46px;position:relative;overflow:hidden}
        .cta .biggear{font-size:52px;opacity:.95}.cta h3{margin:0 0 4px;font-size:21px}.cta p{margin:0;opacity:.85;font-size:14px}
        /* footer */
        footer{background:#0c2036;color:#b9c9dc}.foot-grid{display:grid;grid-template-columns:1.4fr 1fr 1fr 1fr 1fr;gap:20px;padding:44px 0 26px}
        footer b{color:#fff;font-size:14px}footer a{color:#b9c9dc;text-decoration:none;font-size:13.5px;display:block;margin:7px 0}footer a:hover{color:#fff}
        .fbrand{display:flex;gap:10px;align-items:center;color:#fff;margin-bottom:10px}.fbrand .gear{display:grid;place-items:center;width:36px;height:36px;border-radius:50%;background:#fff;color:#0c2036;font-weight:800}
        .copy{border-top:1px solid rgba(255,255,255,.12);padding:16px 0;display:flex;justify-content:space-between;gap:12px;font-size:12.5px;flex-wrap:wrap}
        .reveal{opacity:0;transform:translateY(22px);transition:.6s}html.js .reveal.show{opacity:1;transform:none}
        @media(max-width:960px){.hero-grid,.plat,.testi{grid-template-columns:1fr}.dash-body{grid-template-columns:120px 1fr}.grid8{grid-template-columns:repeat(2,1fr)}.band-grid{grid-template-columns:1fr 1fr}.band .cell{border:0}.trust-grid{grid-template-columns:repeat(2,1fr)}.foot-grid{grid-template-columns:1fr 1fr}.cta{grid-template-columns:1fr;text-align:left}}
        @media(max-width:640px){.nav-links a:not(.btn){display:none}.grid8{grid-template-columns:1fr}.band-grid{grid-template-columns:1fr}.dash-body{grid-template-columns:1fr}.side{flex-direction:row;overflow:auto}}
    </style>
</head>
<body>
<header class="nav"><div class="wrap nav-in">
    <a class="brand" href="{{ url('/') }}"><span class="gear">⚙</span><span><b>{{ $brand }}</b><small>{{ $tagline }}</small></span></a>
    <nav class="nav-links" aria-label="Navigasi utama">
        <a href="{{ url('/') }}" class="active">Beranda</a>
        <a href="#fitur">Fitur</a>
        <a href="#harga">Harga</a>
        <a href="{{ url('/docs') }}">Tentang Kami</a>
        <a href="#faq">FAQ</a>
        <a class="btn btn-outline btn-nav" href="{{ route('login') }}">Login</a>
        <a class="btn btn-solid btn-nav" href="{{ $waLink }}" target="_blank" rel="noopener">Daftar Gratis</a>
    </nav>
</div></header>

<main>
<section class="hero"><div class="wrap hero-grid">
    <div>
        <h1>Kelola Bengkel Lebih Profesional dengan <span class="hl">{{ $brand }}</span></h1>
        <p class="sub">Software manajemen bengkel terpadu untuk meningkatkan produktivitas, transparansi layanan, dan kepuasan pelanggan.</p>
        <div class="hero-cta">
            <a class="btn btn-solid" href="{{ $waLink }}" target="_blank" rel="noopener">Mulai Sekarang <span>→</span></a>
            <a class="btn btn-outline" href="#fitur"><span>▷</span> Lihat Demo</a>
        </div>
        <div class="ticks"><span><i>✔</i>Mudah Digunakan</span><span><i>✔</i>Aman &amp; Terpercaya</span><span><i>✔</i>Support 24/7</span></div>
    </div>
    <div class="dash-wrap reveal show">
        <div class="hero-photo"><video autoplay muted loop playsinline preload="metadata" poster="{{ asset('marketing/landing/hero-workshop.png') }}" aria-label="Video suasana workshop Bengkel Paten"><source src="{{ asset('marketing/landing/hero-workshop.mp4') }}" type="video/mp4"><img src="{{ asset('marketing/landing/hero-workshop.png') }}" alt="Mekanik Bengkel Paten memeriksa kendaraan" width="768" height="512" fetchpriority="high"></video></div>
        <div class="dash-bg"></div>
        <div class="dash" role="img" aria-label="Pratinjau dashboard Bengkel Paten">
            <div class="dash-top"><span class="who"><span class="gear">⚙</span>{{ $brand }} · Dashboard</span><span style="font-size:12px;color:var(--muted)">Cabang Utama ▾ · 👤</span></div>
            <div class="dash-body">
                <div class="side"><a class="on" href="#">Dashboard</a><a href="#">Booking</a><a href="#">Servis</a><a href="#">Inventory</a><a href="#">Laporan</a><a href="#">Pengaturan</a></div>
                <div class="main">
                    <div class="stat-row">
                        <div class="stat"><small>Total Servis</small><b>1.250</b><em>↑ 12%</em></div>
                        <div class="stat"><small>Pendapatan</small><b>Rp 125 jt</b><em>↑ 18%</em></div>
                        <div class="stat"><small>Pelanggan</small><b>850</b><em>↑ 10%</em></div>
                    </div>
                    <div class="chart"><div class="row"><span>Tren Pendapatan</span><span style="border:1px solid var(--line);border-radius:8px;padding:2px 10px;font-weight:600">12 Bulan ▾</span></div>
                        <svg viewBox="0 0 300 110" preserveAspectRatio="none"><polyline points="0,90 30,80 60,82 90,60 120,66 150,48 180,58 210,40 240,52 270,34 300,30" fill="none" stroke="#1f6feb" stroke-width="3" stroke-linecap="round"/><circle cx="300" cy="30" r="4" fill="#1f6feb"/></svg>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div></section>

<div class="wrap"><div class="trust"><div class="trust-grid">
    <div class="trust-item"><span class="ic">🛡️</span><span><b>Keamanan Data</b><small>Tingkat Enterprise</small></span></div>
    <div class="trust-item"><span class="ic">🎧</span><span><b>Dukungan</b><small>Profesional</small></span></div>
    <div class="trust-item"><span class="ic">☁️</span><span><b>Akses Multi-Cabang</b><small>&amp; Multi-User</small></span></div>
    <div class="trust-item"><span class="ic">📊</span><span><b>Laporan Lengkap</b><small>dan Real-Time</small></span></div>
</div></div></div>

<section class="wrap plat reveal">
    <div>
        <div class="kicker">PLATFORM TERPADU</div>
        <h2>Kelola Bengkel Anda dalam Satu Platform Terpadu</h2>
        <p>Dari booking hingga laporan keuangan, semua proses bisnis bengkel kini lebih mudah, efisien, dan terintegrasi.</p>
        <a class="btn btn-solid" href="#fitur">Eksplor Semua Fitur <span>→</span></a>
    </div>
    <div class="shop" role="img" aria-label="Gedung Bengkel Paten"><img src="{{ asset('marketing/landing/workshop-building.png') }}" alt="Gedung Bengkel Paten" loading="lazy" width="768" height="512"><div class="sign">⚙ {{ $brand }}</div></div>
</section>

<section class="wrap sec reveal" id="fitur">
    <div class="kicker">FITUR UNGGULAN</div>
    <h2 class="sec-h">Fitur Lengkap untuk Kebutuhan Bengkel Modern</h2>
    <div class="grid8" style="margin-top:18px">
        <div class="fcard"><span class="fi">🔧</span><b>Manajemen Servis</b><p>Booking, check-in, dan progress servis secara real-time</p></div>
        <div class="fcard"><span class="fi">📦</span><b>Inventory &amp; Sparepart</b><p>Kelola stok dan pergerakan sparepart dengan akurat</p></div>
        <div class="fcard"><span class="fi">🖨️</span><b>POS &amp; Penjualan</b><p>Transaksi sparepart dan jasa lebih cepat</p></div>
        <div class="fcard"><span class="fi">📊</span><b>Laporan &amp; Analitik</b><p>Pantau performa bisnis melalui laporan lengkap</p></div>
        <div class="fcard"><span class="fi">👥</span><b>Manajemen Pelanggan</b><p>Simpan data pelanggan dan riwayat servis</p></div>
        <div class="fcard"><span class="fi">📈</span><b>Akuntansi Terintegrasi</b><p>Pembukuan otomatis dan laporan keuangan</p></div>
        <div class="fcard"><span class="fi">🏢</span><b>Multi-Cabang</b><p>Kelola banyak cabang dalam satu sistem</p></div>
        <div class="fcard"><span class="fi">🛡️</span><b>Portal Pelanggan</b><p>Pelanggan dapat booking dan melihat riwayat servis</p></div>
    </div>
</section>

<div class="wrap"><div class="band reveal"><div class="band-grid">
    <h3>Dipercaya oleh<br>Ratusan Bengkel di Indonesia</h3>
    <div class="cell"><b>🚗 500+</b><small>Bengkel Aktif</small></div>
    <div class="cell"><b>😊 98%</b><small>Tingkat Kepuasan</small></div>
    <div class="cell"><b>⚡ 100%</b><small>Keandalan Sistem</small></div>
</div></div></div>

<section class="wrap testi reveal">
    <div>
        <div class="kicker">TESTIMONI</div>
        <h2 class="sec-h">Apa Kata Mereka?</h2>
        <p class="sec-sub">{{ $brand }} telah membantu banyak pemilik bengkel dalam mengelola bisnis mereka.</p>
        <a class="btn btn-outline" href="#faq">Lihat Semua Testimoni <span>→</span></a>
    </div>
    <div class="tcard">
        <div class="th"><span class="avatar"><img src="{{ asset('marketing/landing/avatar-ahmad.png') }}" alt="Ahmad Santoso" loading="lazy" width="112" height="112"></span><span><b>Ahmad Santoso</b><br><small style="color:var(--muted)">Owner Bengkel Maju Jaya</small><br><span class="stars">★★★★★</span></span><span class="pager" style="margin-left:auto"><button aria-label="prev">‹</button><button aria-label="next">›</button></span></div>
        <p style="color:#33475f;font-size:14.5px">“{{ $brand }} sangat membantu operasional bengkel kami. Laporannya lengkap, stok lebih terkontrol, dan pelanggan lebih puas.”</p>
    </div>
</section>

<div class="wrap"><div class="cta reveal">
    <span class="biggear">⚙️</span>
    <span><h3>Siap Meningkatkan Bisnis Bengkel Anda?</h3><p>Mulai sekarang dan rasakan kemudahannya!</p></span>
    <a class="btn btn-white" href="{{ $waLink }}" target="_blank" rel="noopener">Daftar Gratis Sekarang <span>→</span></a>
</div></div>

<section class="wrap sec reveal" id="harga" style="padding-top:0">
    <div class="kicker">HARGA &amp; DEMO</div>
    <h2 class="sec-h">Mulai dengan harga yang jelas.</h2>
    <p class="sec-sub">Harga aplikasi dan source code mulai <b>Rp {{ number_format($product['starting_price'], 0, ',', '.') }}</b>. Detail paket, lisensi, dan customisasi via WhatsApp.</p>
    <div class="hero-cta"><a class="btn btn-solid" href="{{ $waLink }}" target="_blank" rel="noopener">Minta Penawaran</a><a class="btn btn-outline" href="{{ url('/docs') }}">Dokumentasi</a></div>
</section>

<section class="wrap sec reveal" id="faq" style="padding-top:0">
    <div class="kicker">FAQ</div>
    <h2 class="sec-h">Pertanyaan yang sering muncul.</h2>
    <div class="tcard" style="margin-top:14px">
        <details open><summary><b>Apakah source code diberikan?</b></summary><p style="color:var(--muted)">Ya, sesuai paket dan lisensi yang disepakati.</p></details>
        <details><summary><b>Apakah bisa multi-cabang?</b></summary><p style="color:var(--muted)">Ya, isolasi data cabang dengan hak akses per pengguna.</p></details>
        <details><summary><b>Apakah ada portal pelanggan?</b></summary><p style="color:var(--muted)">Ya, pelanggan dapat booking, melihat status, estimasi, invoice, dan riwayat.</p></details>
    </div>
</section>
</main>

<footer><div class="wrap foot-grid">
    <div><div class="fbrand"><span class="gear">⚙</span><span><b>{{ $brand }}</b><br><small style="color:#8ea3ba">{{ $tagline }}</small></span></div><p style="font-size:13px">Software manajemen bengkel terpadu.</p></div>
    <div><b>Produk</b><a href="#fitur">Fitur</a><a href="#harga">Harga</a><a href="#faq">Demo</a></div>
    <div><b>Perusahaan</b><a href="{{ url('/docs') }}">Tentang Kami</a><a href="#">Karir</a><a href="#">Kontak</a></div>
    <div><b>Bantuan</b><a href="#faq">FAQ</a><a href="{{ url('/docs') }}">Panduan</a><a href="#">Support</a></div>
    <div><b>Ikuti Kami</b><span style="font-size:18px">▶ ⓕ 📷 in</span><br><br><span style="font-size:13px">✉️ info@bengkelpaten.id<br>📞 0812-3456-7890</span></div>
</div><div class="wrap copy"><span>© {{ date('Y') }} {{ $brand }}. All rights reserved.</span><span>Syarat &amp; Ketentuan | Kebijakan Privasi</span></div></footer>

<script>document.documentElement.classList.add('js');(function(){var els=document.querySelectorAll('.reveal');if(!('IntersectionObserver' in window)){els.forEach(function(e){e.classList.add('show')});return}var o=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('show');o.unobserve(e.target)}})},{threshold:.1});els.forEach(function(e){o.observe(e)});setTimeout(function(){els.forEach(function(e){e.classList.add('show')})},3000)})()</script>
</body>
</html>
