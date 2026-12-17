@extends('layouts.public')

@section('title', 'Ledger | Catat uang semudah ngechat')

@section('content')
<main>
    <section class="hero">
        <div class="container hero-layout">
            <div class="hero-copy">
                <span class="pill"><i aria-hidden="true"></i>Catatan keuangan pribadi</span>
                <h1>Catat uang semudah <em>ngechat.</em></h1>
                <p>Ketik "kopi 28rb pakai gopay", geser, beres. Semua dompet, jatah belanja, sampai target nabung kelihatan di satu tempat.</p>
                <div class="actions">
                    <a class="button button-primary" href="/register">
                        Bikin akun
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                    <a class="button button-secondary" href="/login">Udah punya akun? Masuk</a>
                </div>
                <p class="hero-note">Bisa dipasang di HP kayak aplikasi biasa.</p>
            </div>

            <div class="phone">
                <div class="phone-head" aria-hidden="true">
                    <span class="avatar">R</span>
                    <div><small>Selamat pagi</small><b>Hai, Raka!</b></div>
                </div>
                <div aria-hidden="true">
                    <span class="total-label">Total hartamu</span>
                    <b class="total money">Rp 37.858.200</b>
                    <span class="badge">+Rp 2,4 jt bulan ini</span>
                </div>
                <div class="wallets" aria-hidden="true">
                    <div class="wallet green"><small>Bank</small><div><span>BCA Utama</span><b class="money">Rp 26.785.100</b></div></div>
                    <div class="wallet blue"><small>E-wallet</small><div><span>GoPay</span><b class="money">Rp 334.000</b></div></div>
                </div>
                <div class="chat">
                    <span class="bubble-me" id="demo-me">kopi 28rb pakai gopay</span>
                    <span class="bubble-app" id="demo-app" aria-live="polite">Oke, aku catat: Rp 28.000 · Makan &amp; minum · GoPay</span>
                    <form class="demo-form" id="demo-form">
                        <input id="demo-input" type="text" maxlength="80" placeholder="Coba ketik: bensin 50rb pakai bca" aria-label="Coba ketik transaksi">
                        <button type="submit">Kirim</button>
                    </form>
                </div>
                <div class="swipe" aria-hidden="true">
                    <i><svg viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></i>
                    Geser buat simpan
                </div>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="how-title">
        <div class="container">
            <div class="section-head">
                <p class="kicker">Cara kerjanya</p>
                <h2 id="how-title">Tiga langkah, gak pakai ribet.</h2>
            </div>
            <div class="steps">
                <article class="step">
                    <span class="step-num" aria-hidden="true">1</span>
                    <h3>Ketik kayak ngechat</h3>
                    <p>Tulis aja <code>makan siang 35rb</code> atau <code>gaji 8jt masuk bca</code>. Nominal, kategori, dan dompetnya aku isiin.</p>
                </article>
                <article class="step">
                    <span class="step-num" aria-hidden="true">2</span>
                    <h3>Cek, lalu geser</h3>
                    <p>Semua masih bisa kamu ubah. Kalau sudah pas, geser buat simpan dan saldonya langsung ikut berubah.</p>
                </article>
                <article class="step">
                    <span class="step-num" aria-hidden="true">3</span>
                    <h3>Lihat polanya</h3>
                    <p>Total hartamu, sisa jatah belanja, dan ke mana uangmu pergi tiap bulan, semua kelihatan jelas.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="section" aria-labelledby="features-title">
        <div class="container">
            <div class="section-head">
                <p class="kicker">Semua yang kamu butuh</p>
                <h2 id="features-title">Dari jajan harian sampai rencana besar.</h2>
            </div>
            <div class="features">
                <article class="feature">
                    <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="13" rx="3" stroke="currentColor" stroke-width="1.8"/><path d="M16 12.5h2M3 10h18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span>
                    <h3>Semua dompet</h3>
                    <p>Rekening bank, e-wallet, uang tunai, sampai kartu kredit lengkap dengan sisa limitnya.</p>
                </article>
                <article class="feature">
                    <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3a9 9 0 1 0 9 9h-9V3z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M15 3.5A9 9 0 0 1 20.5 9H15V3.5z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span>
                    <h3>Jatah belanja</h3>
                    <p>Kasih batas per kategori. Nanti dikasih tahu kalau sudah hampir habis, biar sempat ngerem.</p>
                </article>
                <article class="feature">
                    <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="4.5" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="1" fill="currentColor"/></svg></span>
                    <h3>Target nabung</h3>
                    <p>Liburan, gadget, atau dana darurat. Rincian kebutuhannya dicatat, progresnya kelihatan.</p>
                </article>
                <article class="feature">
                    <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 8h6M9 12h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span>
                    <h3>Tagihan rutin</h3>
                    <p>Internet, listrik, langganan. Tanggal jatuh temponya diingetin, bisa juga dibayar otomatis dari saldo.</p>
                </article>
                <article class="feature">
                    <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 17l5-5 4 3 7-8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M15 7h5v5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <h3>Investasi</h3>
                    <p>Emas, reksa dana pasar uang, dan deposito. Nilainya ikut dihitung di total hartamu.</p>
                </article>
                <article class="feature">
                    <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M5 5h14a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1h-8l-5 4v-4H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span>
                    <h3>WhatsApp, struk, dan email bank</h3>
                    <p>Catat lewat chat WhatsApp, foto struk, atau tarik notifikasi transaksi dari Gmail. Semua dicek dulu sebelum disimpan.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="section" aria-label="Privasi">
        <div class="container">
            <aside class="callout">
                <div class="callout-copy">
                    <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M12 3 5 6v5c0 4.4 2.9 8.1 7 9.4 4.1-1.3 7-5 7-9.4V6l-7-3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <div>
                        <h3>Datamu tetap punyamu</h3>
                        <p>Ledger gak menjual data pribadi atau data keuanganmu. Baca kebijakan privasinya buat tahu data apa saja yang diproses dan kenapa.</p>
                    </div>
                </div>
                <a class="button button-secondary" href="{{ route('privacy-policy') }}">Baca kebijakan privasi</a>
            </aside>
        </div>
    </section>

    <section class="section" aria-labelledby="cta-title">
        <div class="container">
            <div class="cta">
                <h2 id="cta-title">Mulai dari yang kecil, <em>kopi pagi juga dihitung.</em></h2>
                <p>Bikin akun, tambah dompet pertamamu, lalu catat transaksi pertama. Cuma butuh satu menit.</p>
                <a class="button button-primary" href="/register">Bikin akun sekarang</a>
            </div>
        </div>
    </section>
</main>

<script>
(function () {
    var cats = [[/kopi|makan|bakso|nasi|jajan|mie|ayam|resto|minum/, 'Makan & minum'], [/bensin|grab|gojek|ojol|parkir|tol|bus|krl|mrt/, 'Transportasi'], [/listrik|pulsa|wifi|internet|air|token/, 'Tagihan'], [/gaji|bonus|transfer masuk|dapat/, 'Pemasukan'], [/film|nonton|game|spotify|netflix/, 'Hiburan'], [/belanja|beli|shopee|tokopedia|baju/, 'Belanja']];
    var wallets = [[/gopay/, 'GoPay'], [/ovo/, 'OVO'], [/dana/, 'DANA'], [/bca/, 'BCA'], [/bri/, 'BRI'], [/mandiri/, 'Mandiri'], [/tunai|cash/, 'Tunai']];
    function amount(t) {
        var m = t.match(/(\d+(?:[.,]\d+)?)\s*(rb|ribu|k|jt|juta)?/i);
        if (!m) return null;
        var n = parseFloat(m[1].replace(',', '.')), u = (m[2] || '').toLowerCase();
        if (u === 'jt' || u === 'juta') n *= 1e6; else if (u) n *= 1e3; else if (/\.\d{3}/.test(m[1])) n = parseFloat(m[1].replace(/\./g, ''));
        return Math.round(n);
    }
    function pick(list, t, d) { for (var i = 0; i < list.length; i++) if (list[i][0].test(t)) return list[i][1]; return d; }
    document.getElementById('demo-form').addEventListener('submit', function (e) {
        e.preventDefault();
        var input = document.getElementById('demo-input'), text = input.value.trim();
        if (!text) return;
        var low = text.toLowerCase(), n = amount(low);
        document.getElementById('demo-me').textContent = text;
        document.getElementById('demo-app').textContent = n
            ? 'Oke, aku catat: Rp ' + n.toLocaleString('id-ID') + ' · ' + pick(cats, low, 'Lainnya') + ' · ' + pick(wallets, low, 'Tunai')
            : 'Belum ketemu nominalnya. Coba tulis kayak "kopi 28rb pakai gopay".';
        input.value = '';
    });
})();
</script>
@endsection
