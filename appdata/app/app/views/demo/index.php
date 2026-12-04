<?php
$grup = [];
foreach ($skenario as $k => [$g, $label, $harap, $butuh]) {
    $grup[$g][] = [$k, $label, $harap, $butuh];
}
$bisa = $daftarPem !== [];
?>
<div class="page-head"><div><h1>Demo Mode</h1><p class="muted" style="margin:0">Simulasikan jatuh tempo pada sewa nyata tanpa menunggu harinya.</p></div></div>

<div class="alert alert-warn">
  <strong>Demo Mode aktif.</strong> Skenario <strong>mengubah tanggal dan status pada sewa yang Anda pilih</strong>, lalu menjalankan penjadwal sungguhan.
  Pakai akun penyewa khusus demo, bukan penyewa asli. Matikan dengan <code>DEMO_MODE=false</code> di <code>.env</code> lalu <code>docker compose up -d</code>. <strong>Jangan aktifkan di produksi.</strong>
</div>

<div class="card">
  <h2>Alur demo</h2>
  <ol style="margin:0;padding-left:20px;line-height:1.8">
    <li>Buat <strong>akun penyewa demo</strong> di bawah (kosong, tanpa kamar).</li>
    <li>Login sebagai penyewa demo (jendela incognito), <strong>pilih kamar</strong>, pesan, dan upload bukti DP.</li>
    <li>Di akun admin, setujui DP; penyewa upload pelunasan; admin setujui sampai sewa <em>Aktif</em>.</li>
    <li>Kembali ke halaman ini, pilih penyewa dan sewanya, lalu jalankan skenario jatuh tempo.</li>
  </ol>
</div>

<div class="card">
  <h2>1. Akun penyewa demo</h2>
  <?php if ($akun === null): ?>
    <p class="muted">Belum ada. Akun dibuat <strong>kosong</strong> (tanpa kamar dan tagihan); Anda memesan kamar lewat akun ini seperti penyewa biasa.</p>
    <form method="post" action="/demo/akun"><?= csrf_field() ?><button class="btn" type="submit">Buat akun penyewa demo</button></form>
  <?php else: ?>
    <dl class="kv">
      <dt>Username</dt><dd><code><?= e(DemoService::USERNAME) ?></code></dd>
      <dt>Password</dt><dd><code><?= e(DemoService::PASSWORD) ?></code></dd>
    </dl>
    <div class="btn-row" style="margin-top:12px">
      <form method="post" action="/demo/reset" data-confirm="Kosongkan akun demo? Semua pemesanan, tagihan, pembayaran, dan notifikasinya dihapus; kamar dibebaskan."><?= csrf_field() ?><button class="btn btn-outline" type="submit">Reset akun demo (kosongkan)</button></form>
      <form method="post" action="/demo/hapus" data-confirm="Hapus akun penyewa demo beserta seluruh datanya?"><?= csrf_field() ?><button class="btn btn-danger" type="submit">Hapus akun demo</button></form>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>2. Pilih penyewa</h2>
  <form method="get" action="/demo">
    <div class="field" style="margin-bottom:0">
      <label for="penyewa">Penyewa</label>
      <select id="penyewa" name="penyewa" onchange="this.form.submit()">
        <option value="0">- pilih penyewa -</option>
        <?php foreach ($penyewa as $p): ?>
          <option value="<?= (int)$p['id_pengguna'] ?>" <?= (int)$idPenyewa === (int)$p['id_pengguna'] ? 'selected' : '' ?>><?= e($p['nama']) ?> (<?= e($p['username']) ?>)<?= $p['username'] === DemoService::USERNAME ? ' - akun demo' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <div class="hint">Berisi semua penyewa aktif, termasuk akun yang baru Anda buat saat demo.</div>
    </div>
  </form>
</div>

<form method="post" action="/demo/skenario" data-confirm="Terapkan skenario pada sewa terpilih? Tanggal/status sewa itu akan diubah.">
<?= csrf_field() ?>
<input type="hidden" name="penyewa" value="<?= (int)$idPenyewa ?>">
<div class="card">
  <h2>3. Pilih sewa</h2>
  <?php if (!$bisa): ?>
    <div class="empty">Penyewa ini belum punya pemesanan yang berjalan. Masuk sebagai penyewa tersebut, pilih kamar, lalu pesan dulu.</div>
  <?php else: ?>
    <div class="field" style="margin-bottom:0">
      <label for="id_pemesanan">Sewa / pemesanan</label>
      <select id="id_pemesanan" name="id_pemesanan" onchange="location='/demo?penyewa=<?= (int)$idPenyewa ?>&amp;pemesanan='+this.value">
        <?php foreach ($daftarPem as $d): ?>
          <option value="<?= (int)$d['id_pemesanan'] ?>" <?= (int)$idPem === (int)$d['id_pemesanan'] ? 'selected' : '' ?>>Kamar <?= e($d['nomor_kamar']) ?> &middot; <?= e($d['status']) ?> (#<?= (int)$d['id_pemesanan'] ?>)</option>
        <?php endforeach; ?>
      </select>
      <div class="hint">Setiap skenario membutuhkan status tertentu (tercantum di tabel). Skenario yang tidak cocok akan ditolak dengan pesan jelas.</div>
    </div>
  <?php endif; ?>
</div>

<?php foreach ($grup as $nama => $daftar): ?>
<div class="card">
  <h2><?= e($nama) ?></h2>
  <div class="table-wrap">
    <table class="table-cards">
      <thead><tr><th>Skenario</th><th>Butuh sewa</th><th>Yang harus terlihat</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($daftar as [$k, $label, $harap, $butuh]): ?>
        <tr>
          <td data-label="Skenario"><strong><?= e($label) ?></strong></td>
          <td data-label="Butuh sewa"><?= badge($butuh) ?></td>
          <td data-label="Harapan"><?= e($harap) ?></td>
          <td><button class="btn btn-sm" type="submit" name="skenario" value="<?= e($k) ?>" <?= $bisa ? '' : 'disabled' ?>>Jalankan</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endforeach; ?>
</form>

<div class="card">
  <h2>Kendali</h2>
  <div class="btn-row">
    <form method="post" action="/demo/penjadwal"><?= csrf_field() ?><button class="btn btn-outline" type="submit">Jalankan penjadwal sekarang</button></form>
    <?php if (Auth::role() === 'admin'): ?>
      <a class="btn btn-outline" href="/admin/verifikasi">Verifikasi Pembayaran</a>
      <a class="btn btn-outline" href="/admin/belum-bayar">Penyewa Belum Bayar</a>
    <?php endif; ?>
    <a class="btn btn-outline" href="/dashboard">Dashboard</a>
  </div>
  <p class="muted small" style="margin:12px 0 0">Penjadwal juga berjalan sendiri tiap 5 menit. Tombol ini hanya untuk memprosesnya langsung.</p>
</div>

<div class="card">
  <h2>Kondisi sewa terpilih</h2>
  <?php if ($status === null): ?>
    <div class="empty">Pilih penyewa dan sewa untuk melihat kondisinya.</div>
  <?php else: $p = $status['pemesanan']; ?>
    <dl class="kv">
      <dt>Penyewa</dt><dd><strong><?= e($status['user']['nama'] ?? '-') ?></strong> <span class="muted">(<?= e($status['user']['username'] ?? '-') ?>)</span></dd>
      <dt>Kamar</dt><dd><?= e($status['kamar']['nomor_kamar'] ?? '-') ?> <?= badge($status['kamar']['status'] ?? '-') ?></dd>
      <dt>Pemesanan</dt><dd>#<?= (int)$p['id_pemesanan'] ?> <?= badge($p['status']) ?></dd>
      <?php if ($p['tanggal_mulai_sewa']): ?><dt>Mulai sewa</dt><dd><?= e(tgl($p['tanggal_mulai_sewa'])) ?></dd><?php endif; ?>
      <dt>Status tunggakan</dt><dd><?= !empty($status['menunggak']) ? badge('Menunggak', 'danger') . ' fitur keluhan terkunci' : 'Tidak menunggak' ?></dd>
    </dl>

    <?php if ($status['tagihan'] !== []): ?>
    <h3 style="margin-top:16px">Tagihan</h3>
    <div class="table-wrap">
      <table class="table-cards">
        <thead><tr><th>Jenis</th><th class="num">Pokok</th><th class="num">Denda</th><th class="num">Total</th><th>Jatuh tempo</th><th>Telat</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($status['tagihan'] as $t):
            $f = fase_tagihan($t);
            $putus = in_array($t['jenis'], ['Sewa Bulanan', 'Sewa Tahunan'], true) && in_array($t['status'], ['Belum Dibayar', 'Terlambat'], true) && hari_telat($t['jatuh_tempo']) > $status['batasPutus'];
        ?>
          <tr>
            <td data-label="Jenis"><?= e($t['jenis']) ?><?= $t['periode_ke'] ? ' #' . (int)$t['periode_ke'] : '' ?></td>
            <td data-label="Pokok" class="num"><?= rupiah($t['jumlah']) ?></td>
            <td data-label="Denda" class="num"><?= (float)$t['denda'] > 0 ? e(rupiah($t['denda'])) : '-' ?></td>
            <td data-label="Total" class="num"><strong><?= rupiah(total_tagihan($t)) ?></strong></td>
            <td data-label="Jatuh tempo"><?= e(tgl($t['jatuh_tempo'], true)) ?></td>
            <td data-label="Telat"><?= $f['kelas'] !== null ? hari_telat($t['jatuh_tempo']) . ' hari' : '-' ?></td>
            <td data-label="Status"><?= badge($f['label'], $f['kelas']) ?><?= $putus ? ' ' . badge('Siap diputus', 'danger') : '' ?><?= janji_info($t) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <?php if ($status['pembayaran'] !== []): ?>
      <h3 style="margin-top:16px">Pembayaran</h3>
      <?php foreach ($status['pembayaran'] as $b): ?><div><?= e($b['jenis']) ?> &middot; <?= rupiah($b['jumlah']) ?> <?= badge($b['status']) ?></div><?php endforeach; ?>
    <?php endif; ?>

    <h3 style="margin-top:16px">Notifikasi penyewa</h3>
    <?php if ($status['notif'] === []): ?>
      <div class="muted">Belum ada notifikasi.</div>
    <?php else: foreach ($status['notif'] as $n): ?>
      <div class="notif"><div><?= e($n['pesan']) ?><div class="meta"><?= e(tgl($n['tanggal_kirim'], true)) ?></div></div></div>
    <?php endforeach; endif; ?>
  <?php endif; ?>
</div>
