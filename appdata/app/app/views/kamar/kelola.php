<?php
$role = Auth::role();
$bisaKelola = in_array($role, ['admin', 'pemilik'], true);
$bisaMaintenance = in_array($role, ['admin', 'pengelola'], true);
$cur = $status ?? '';
?>
<div class="page-head">
  <div><h1><?= $bisaKelola ? 'Kelola Kamar' : 'Data Kamar' ?></h1><p class="muted" style="margin:0"><?= (int)$d['total'] ?> kamar<?= $cur !== '' ? ' berstatus ' . e($cur) : '' ?></p></div>
  <?php if ($bisaKelola): ?><a class="btn" href="/admin/kamar/baru">+ Tambah Kamar</a><?php endif; ?>
</div>

<div class="filter">
  <?php foreach (['' => 'Semua', 'Tersedia' => 'Tersedia', 'Dipesan' => 'Dipesan', 'Terisi' => 'Terisi', 'Maintenance' => 'Maintenance'] as $v => $label): ?>
    <a class="<?= $cur === $v ? 'active' : '' ?>" href="/admin/kamar<?= $v !== '' ? '?status=' . urlencode($v) : '' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<div class="card">
  <?php if ($d['rows'] === []): ?>
    <div class="empty">Belum ada data kamar<?= $cur !== '' ? ' dengan status tersebut' : '' ?>.</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table-cards">
      <thead><tr><th>Kamar</th><th>Luas</th><th class="num">Biaya / bulan</th><th class="num" title="Biaya per bulan dikurangi DP">Sisa setelah DP</th><th>Status</th><th>Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($d['rows'] as $k): ?>
        <tr>
          <td data-label="Kamar"><strong><?= e($k['nomor_kamar']) ?></strong></td>
          <td data-label="Luas"><?= e(rtrim(rtrim((string)$k['luas'], '0'), '.')) ?> m&sup2;</td>
          <td data-label="Biaya / bulan" class="num"><?= rupiah($k['biaya_per_bulan']) ?></td>
          <td data-label="Sisa setelah DP" class="num">
            <?php $dp = round((float)$k['biaya_per_bulan'] * PemesananService::persenDp() / 100, 2); ?>
            <?= rupiah((float)$k['biaya_per_bulan'] - $dp) ?>
            <div class="small muted">DP <?= rupiah($dp) ?></div>
          </td>
          <td data-label="Status">
            <?= badge($k['status']) ?>
            <?php $sa = $sewaAktif[(int)$k['id_kamar']] ?? null; ?>
            <?php if ($sa && ($sa['status_keluar'] ?? null) === 'Diajukan'): ?>
              <div class="small" style="margin-top:4px"><?= badge('Ajukan Keluar', 'warn') ?> <?= e(tgl($sa['tanggal_keluar_rencana'])) ?></div>
              <div class="small muted"><?= e($sa['nama_penyewa']) ?>: <?= e($sa['alasan_keluar']) ?></div>
            <?php endif; ?>
          </td>
          <td data-label="Aksi">
            <div class="row-actions">
              <?php if ($bisaKelola): ?><a class="btn btn-outline btn-sm" href="/admin/kamar/<?= (int)$k['id_kamar'] ?>/ubah">Ubah</a><?php endif; ?>
              <?php if ($bisaMaintenance && $k['status'] === 'Maintenance'): ?>
                <form method="post" action="/admin/kamar/<?= (int)$k['id_kamar'] ?>/maintenance" data-confirm="Tandai maintenance kamar <?= e($k['nomor_kamar']) ?> selesai? Kamar akan kembali Tersedia.">
                  <?= csrf_field() ?><input type="hidden" name="status" value="Tersedia">
                  <button class="btn btn-sm" type="submit">Selesai Maintenance</button>
                </form>
              <?php elseif ($bisaMaintenance && $k['status'] === 'Tersedia'): ?>
                <form method="post" action="/admin/kamar/<?= (int)$k['id_kamar'] ?>/maintenance" data-confirm="Tandai kamar <?= e($k['nomor_kamar']) ?> sedang Maintenance?">
                  <?= csrf_field() ?><input type="hidden" name="status" value="Maintenance">
                  <button class="btn btn-outline btn-sm" type="submit">Maintenance</button>
                </form>
              <?php endif; ?>
              <?php if ($sa && ($sa['status_keluar'] ?? null) === 'Diajukan' && ($bisaMaintenance || $bisaKelola)): ?>
                <form method="post" action="/admin/pemesanan/<?= (int)$sa['id_pemesanan'] ?>/akhiri" data-confirm="Selesaikan keluar sewa kamar <?= e($k['nomor_kamar']) ?>? Status kamar akan menjadi Maintenance." style="display:flex;flex-direction:column;gap:4px;align-items:flex-start">
                  <?= csrf_field() ?>
                  <label class="small" style="display:flex;gap:4px;align-items:center"><input type="checkbox" name="cek_kamar" value="1" required style="width:auto"> Kondisi kamar dicek</label>
                  <label class="small" style="display:flex;gap:4px;align-items:center"><input type="checkbox" name="cek_kunci" value="1" required style="width:auto"> Kunci &amp; akses kembali</label>
                  <button class="btn btn-sm" type="submit">Selesaikan Keluar</button>
                </form>
              <?php elseif ($bisaKelola && $sa): ?>
                <form method="post" action="/admin/pemesanan/<?= (int)$sa['id_pemesanan'] ?>/akhiri" data-confirm="Akhiri sewa kamar <?= e($k['nomor_kamar']) ?>? Status kamar akan menjadi Maintenance.">
                  <?= csrf_field() ?><button class="btn btn-outline btn-sm" type="submit">Akhiri Sewa</button>
                </form>
              <?php endif; ?>
              <?php if ($bisaKelola): ?>
              <form method="post" action="/admin/kamar/<?= (int)$k['id_kamar'] ?>/hapus" data-confirm="Hapus kamar <?= e($k['nomor_kamar']) ?>? Tindakan ini tidak dapat dibatalkan.">
                <?= csrf_field() ?><button class="btn btn-danger btn-sm" type="submit">Hapus</button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination($page, $d['pages']) ?>
  <?php endif; ?>
</div>
