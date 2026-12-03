<?php
$grup = [];
foreach ($skenario as $k => [$g, $label, $harap]) {
    $grup[$g][] = [$k, $label, $harap];
}
?>
<div class="page-head"><div><h1>Demo Mode</h1><p class="muted" style="margin:0">Simulasikan seluruh alur jatuh tempo tanpa menunggu harinya.</p></div></div>

<div class="alert alert-warn">
  <strong>Demo Mode aktif.</strong> Skenario hanya mengubah data demo (penyewa <code>demo_penyewa</code> dan kamar <code>DEMO</code>), lalu menjalankan penjadwal sungguhan.
  Matikan lewat <code>DEMO_MODE=false</code> di <code>.env</code>, jalankan <code>docker compose up -d</code>. <strong>Jangan aktifkan di server produksi.</strong>
</div>

<?php foreach ($grup as $nama => $daftar): ?>
<div class="card">
  <h2><?= e($nama) ?></h2>
  <div class="table-wrap">
    <table class="table-cards">
      <thead><tr><th>Skenario</th><th>Yang harus terlihat</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($daftar as [$k, $label, $harap]): ?>
        <tr>
          <td data-label="Skenario"><strong><?= e($label) ?></strong></td>
          <td data-label="Harapan"><?= e($harap) ?></td>
          <td>
            <form method="post" action="/demo/skenario" data-confirm="Siapkan skenario &quot;<?= e($label) ?>&quot;? Data demo sebelumnya akan diganti.">
              <?= csrf_field() ?><input type="hidden" name="skenario" value="<?= e($k) ?>">
              <button class="btn btn-sm" type="submit">Jalankan</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endforeach; ?>

<div class="card">
  <h2>Kendali</h2>
  <div class="btn-row">
    <form method="post" action="/demo/penjadwal"><?= csrf_field() ?><button class="btn btn-outline" type="submit">Jalankan penjadwal sekarang</button></form>
    <form method="post" action="/demo/hapus" data-confirm="Hapus semua data demo (penyewa, kamar, tagihan, notifikasi)?"><?= csrf_field() ?><button class="btn btn-danger" type="submit">Hapus data demo</button></form>
    <?php if (Auth::role() === 'admin'): ?><a class="btn btn-outline" href="/admin/belum-bayar">Penyewa Belum Bayar</a><?php endif; ?>
    <a class="btn btn-outline" href="/dashboard">Dashboard</a>
  </div>
  <p class="muted small" style="margin:12px 0 0">Penjadwal juga berjalan sendiri tiap 5 menit. Tombol ini hanya untuk memprosesnya langsung.</p>
</div>

<div class="card">
  <h2>Kondisi saat ini</h2>
  <?php if (!$status['siap']): ?>
    <div class="empty">Belum ada data demo. Pilih skenario di atas.</div>
  <?php else: $p = $status['pemesanan']; ?>
    <dl class="kv">
      <dt>Kamar demo</dt><dd><?= e($status['kamar']['nomor_kamar']) ?> <?= badge($status['kamar']['status']) ?></dd>
      <dt>Pemesanan</dt><dd><?= $p ? '#' . (int)$p['id_pemesanan'] . ' ' . badge($p['status']) : '-' ?></dd>
      <?php if ($p && $p['tanggal_mulai_sewa']): ?><dt>Mulai sewa</dt><dd><?= e(tgl($p['tanggal_mulai_sewa'])) ?></dd><?php endif; ?>
      <dt>Penyewa demo</dt><dd><?= !empty($status['menunggak']) ? badge('Menunggak', 'danger') . ' fitur keluhan terkunci' : 'Tidak menunggak' ?></dd>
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

    <h3 style="margin-top:16px">Notifikasi penyewa demo</h3>
    <?php if ($status['notif'] === []): ?>
      <div class="muted">Belum ada notifikasi.</div>
    <?php else: foreach ($status['notif'] as $n): ?>
      <div class="notif"><div><?= e($n['pesan']) ?><div class="meta"><?= e(tgl($n['tanggal_kirim'], true)) ?></div></div></div>
    <?php endforeach; endif; ?>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Lihat dari sisi penyewa</h2>
  <p class="muted">Buka jendela incognito atau browser lain, lalu masuk sebagai penyewa demo untuk melihat banner, notifikasi, dan kunci keluhan.</p>
  <dl class="kv">
    <dt>Username</dt><dd><code><?= e(DemoService::USERNAME) ?></code></dd>
    <dt>Password</dt><dd><code><?= e(DemoService::PASSWORD) ?></code></dd>
  </dl>
</div>
