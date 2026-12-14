<div class="page-head"><div><h1>Dashboard Pengelola</h1><p class="muted" style="margin:0">Verifikasi pembayaran dan maintenance kamar.</p></div></div>

<div class="grid grid-4" style="margin-bottom:16px">
  <div class="stat"><div class="n"><?= (int)$totalKamar ?></div><div class="l">Total Kamar</div></div>
  <div class="stat"><div class="n"><?= (int)$status['Tersedia'] ?></div><div class="l">Kamar Tersedia</div></div>
  <a class="stat warn" href="/admin/kamar?status=Maintenance" style="text-decoration:none;color:inherit"><div class="n"><?= (int)($status['Maintenance'] ?? 0) ?></div><div class="l">Perlu Maintenance</div></a>
  <a class="stat info" href="/admin/verifikasi" style="text-decoration:none;color:inherit"><div class="n"><?= (int)$jumlahMenunggu ?></div><div class="l">Menunggu Verifikasi</div></a>
</div>

<div class="card"><h2>Status Kamar</h2><?php include __DIR__ . '/_status.php'; ?></div>

<div class="card">
  <h2>Kamar Dalam Maintenance</h2>
  <?php if ($kamarMaintenance === []): ?>
    <div class="empty">Tidak ada kamar yang sedang dalam maintenance.</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table-cards">
      <thead><tr><th>Kamar</th><th>Luas</th><th>Status</th><th>Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($kamarMaintenance as $k): ?>
        <tr>
          <td data-label="Kamar"><strong>Kamar <?= e($k['nomor_kamar']) ?></strong></td>
          <td data-label="Luas"><?= e(rtrim(rtrim((string)$k['luas'], '0'), '.')) ?> m&sup2;</td>
          <td data-label="Status"><?= badge($k['status']) ?></td>
          <td data-label="Aksi">
            <form method="post" action="/admin/kamar/<?= (int)$k['id_kamar'] ?>/maintenance" data-confirm="Tandai maintenance kamar <?= e($k['nomor_kamar']) ?> selesai? Kamar akan kembali Tersedia.">
              <?= csrf_field() ?>
              <input type="hidden" name="status" value="Tersedia">
              <button class="btn btn-sm" type="submit">Selesai Maintenance</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Pembayaran Menunggu Verifikasi</h2>
  <?php if ($menunggu === []): ?>
    <div class="empty">Tidak ada pembayaran yang menunggu verifikasi.</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table-cards">
      <thead><tr><th>Dibayar</th><th>Penyewa</th><th>Kamar</th><th>Jenis</th><th class="num">Jumlah</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($menunggu as $x): ?>
        <tr>
          <td data-label="Dibayar"><?= e(tgl($x['tanggal_bayar'], true)) ?></td>
          <td data-label="Penyewa"><?= e($x['nama_penyewa']) ?></td>
          <td data-label="Kamar"><?= e($x['nomor_kamar']) ?></td>
          <td data-label="Jenis"><?= e($x['jenis']) ?></td>
          <td data-label="Jumlah" class="num"><?= rupiah($x['jumlah']) ?></td>
          <td><a class="btn btn-sm" href="/admin/verifikasi/<?= (int)$x['id_pembayaran'] ?>">Tinjau</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
