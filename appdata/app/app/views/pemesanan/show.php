<p class="small"><a href="/pemesanan">&larr; Pemesanan saya</a></p>
<div class="page-head">
  <div><h1>Pemesanan #<?= (int)$p['id_pemesanan'] ?> &middot; Kamar <?= e($p['nomor_kamar']) ?></h1></div>
  <?= badge($p['status']) ?>
</div>

<div class="card">
  <h2>Ringkasan</h2>
  <dl class="kv">
    <dt>Tanggal pesan</dt><dd><?= e(tgl($p['tanggal_pesan'], true)) ?></dd>
    <dt>Tanggal kunjungan</dt><dd><?= e(tgl($p['tanggal_kunjungan'])) ?></dd>
    <dt>Tanggal masuk</dt><dd><?= e(tgl($p['tanggal_masuk'])) ?></dd>
    <?php if ($p['tanggal_mulai_sewa']): ?><dt>Mulai sewa</dt><dd><?= e(tgl($p['tanggal_mulai_sewa'])) ?></dd><?php endif; ?>
    <?php if ($p['status'] === 'Menunggu DP'): ?><dt>Batas bayar DP</dt><dd><strong style="color:var(--bahaya)"><?= e(tgl($p['batas_bayar_dp'], true)) ?></strong></dd><?php endif; ?>
    <?php if ($p['alasan_batal']): ?><dt>Alasan pembatalan</dt><dd><?= e($p['alasan_batal']) ?></dd><?php endif; ?>
  </dl>
</div>

<?php if ($p['status'] === 'Menunggu Pelunasan'): ?>
  <div class="alert alert-info"><strong>Penting:</strong> saat kunjungan, jika kamar sudah sesuai dan Anda setuju (OK), serahkan <strong>fotokopi KTP</strong> kepada pengelola kos sebelum melunasi pembayaran.</div>
<?php endif; ?>

<div class="card">
  <h2>Tagihan</h2>
  <div class="table-wrap">
    <table class="table-cards">
      <thead><tr><th>Jenis</th><th class="num">Jumlah</th><th>Jatuh tempo</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($tagihan as $t): ?>
        <tr>
          <td data-label="Jenis"><?= e($t['jenis']) ?><?= $t['periode_ke'] ? ' #' . (int)$t['periode_ke'] : '' ?></td>
          <td data-label="Jumlah" class="num"><?= tampil_total_tagihan($t) ?></td>
          <td data-label="Jatuh tempo"><?= e(tgl($t['jatuh_tempo'], $t['jenis'] === 'DP')) ?></td>
          <td data-label="Status"><?= badge_tagihan($t) ?><?= janji_info($t) ?>
            <?php if ($t['status_bayar'] === 'Ditolak' && $t['status'] === 'Belum Dibayar'): ?><div class="small" style="color:var(--bahaya)">Ditolak: <?= e($t['catatan_bayar']) ?></div><?php endif; ?>
          </td>
          <td><?php if ($t['bisa_unggah']): ?><a class="btn btn-sm" href="/pembayaran/upload/<?= (int)$t['id_tagihan'] ?>">Upload Bukti</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (in_array($p['status'], ['Menunggu DP', 'Menunggu Pelunasan'], true)): ?>
  <div class="card form-wide">
    <h2>Batalkan Pemesanan</h2>
    <p class="muted">
      <?php if ($p['status'] === 'Menunggu Pelunasan'): ?>
        Setelah melihat kamar dan merasa tidak cocok, Anda dapat membatalkan sebelum jatuh tempo pelunasan. DP dikembalikan penuh oleh admin.
      <?php else: ?>
        Pemesanan dapat dibatalkan selama menunggu DP. Jika Anda sudah mengunggah bukti DP, nominalnya akan dikembalikan oleh admin.
      <?php endif; ?>
    </p>
    <form method="post" action="/pemesanan/<?= (int)$p['id_pemesanan'] ?>/batal" data-confirm="Yakin ingin membatalkan pemesanan ini?">
      <?= csrf_field() ?>
      <div class="field">
        <label for="alasan">Alasan pembatalan</label>
        <input type="text" id="alasan" name="alasan" maxlength="255" required placeholder="mis. Kamar tidak sesuai setelah dilihat">
      </div>
      <button class="btn btn-danger" type="submit">Batalkan Pemesanan</button>
    </form>
  </div>
<?php elseif ($p['status'] === 'Aktif'): ?>
  <?php if (($p['status_keluar'] ?? null) === 'Diajukan'): ?>
    <div class="card form-wide">
      <div class="page-head" style="margin-bottom:8px">
        <h2 style="margin:0">Pengajuan Berhenti Menyewa</h2>
        <?= badge('Diajukan') ?>
      </div>
      <dl class="kv">
        <dt>Rencana tanggal keluar</dt><dd><strong><?= e(tgl($p['tanggal_keluar_rencana'])) ?></strong></dd>
        <dt>Alasan</dt><dd><?= e($p['alasan_keluar']) ?></dd>
      </dl>
      <div class="alert alert-info" style="margin-top:12px">
        Pengajuan Anda sedang diproses. Sebelum keluar, pengelola akan mengecek kondisi kamar (cat tembok, kasur, AC, kamar mandi, dll.) dan seluruh kunci kamar, kunci gerbang, serta kartu akses wajib dikembalikan lengkap. Pastikan seluruh tagihan telah lunas.
      </div>
      <form method="post" action="/pemesanan/<?= (int)$p['id_pemesanan'] ?>/batal-berhenti" data-confirm="Batalkan pengajuan berhenti menyewa? Anda akan tetap melanjutkan sewa.">
        <?= csrf_field() ?>
        <button class="btn btn-outline btn-sm" type="submit">Batalkan Pengajuan Keluar</button>
      </form>
    </div>
  <?php else:
    $adaTunggakan = false;
    $hariIni = date('Y-m-d');
    foreach ($tagihan as $t) {
        $jt = substr((string)($t['jatuh_tempo'] ?? ''), 0, 10);
        if ($t['status'] === 'Terlambat' || (in_array($t['status'], ['Belum Dibayar', 'Menunggu Verifikasi'], true) && $jt !== '' && $jt <= $hariIni)) {
            $adaTunggakan = true;
            break;
        }
    }
  ?>
    <div class="card form-wide">
      <h2>Berhenti Menyewa Kosan</h2>
      <div class="alert alert-info" style="margin-bottom:14px">
        <strong>Syarat &amp; Ketentuan Berhenti Menyewa:</strong>
        <ul style="margin:6px 0 0 18px;padding:0">
          <li><strong>Pemberitahuan Sebelumnya (Notice Period):</strong> Disarankan mengajukan minimal 14&ndash;30 hari sebelum rencana keluar.</li>
          <li><strong>Sisa Uang Sewa:</strong> Uang sewa yang sudah dibayarkan untuk periode berjalan tidak dapat dikembalikan (<em>non-refundable</em>) jika berhenti di tengah jalan.</li>
          <li><strong>Bebas Tunggakan:</strong> Seluruh tagihan yang sudah jatuh tempo dan denda (jika ada) wajib lunas. Tagihan bulan berikutnya yang belum jatuh tempo akan dibatalkan otomatis saat sewa berakhir.</li>
          <li><strong>Pengecekan Kamar &amp; Kunci:</strong> Pengelola akan mengecek kondisi kamar (cat tembok, kasur, AC, kamar mandi, dll.) dan kunci kamar, kunci gerbang, serta kartu akses wajib dikembalikan lengkap.</li>
        </ul>
      </div>
      <?php if ($adaTunggakan): ?>
        <div class="alert alert-error" style="margin-bottom:0">
          Anda masih memiliki tunggakan tagihan yang sudah jatuh tempo. Silakan lunasi terlebih dahulu di halaman <a href="/pembayaran">Pembayaran</a> sebelum mengajukan berhenti menyewa.
        </div>
      <?php else: ?>
      <form method="post" action="/pemesanan/<?= (int)$p['id_pemesanan'] ?>/berhenti" data-confirm="Kirim pengajuan berhenti menyewa? Pastikan Anda telah membaca seluruh syarat dan ketentuan.">
        <?= csrf_field() ?>
        <div class="cols-2">
          <div class="field">
            <label for="tanggal_keluar">Rencana tanggal keluar</label>
            <input type="date" id="tanggal_keluar" name="tanggal_keluar" min="<?= date('Y-m-d') ?>" value="<?= e(old('tanggal_keluar', date('Y-m-d', strtotime('+14 days')))) ?>" required>
            <div class="hint" id="hNotice">Disarankan minimal 14 hari dari hari ini (<?= e(tgl(date('Y-m-d', strtotime('+14 days')))) ?>).</div>
          </div>
          <div class="field">
            <label for="alasan_keluar">Alasan berhenti menyewa</label>
            <input type="text" id="alasan_keluar" name="alasan" maxlength="255" value="<?= e(old('alasan')) ?>" required placeholder="mis. Pindah kerja / selesai kuliah">
          </div>
        </div>
        <div class="field">
          <label style="display:flex;gap:8px;align-items:flex-start;font-weight:400;cursor:pointer">
            <input type="checkbox" name="setuju" value="1" required style="width:auto;margin-top:3px">
            <span>Saya menyetujui ketentuan notice period, sisa uang sewa tidak dapat dikembalikan, tidak ada tunggakan tagihan, serta bersedia menjalani pengecekan kamar dan pengembalian kunci/kartu akses lengkap.</span>
          </label>
        </div>
        <button class="btn btn-danger" type="submit">Ajukan Berhenti Menyewa</button>
      </form>
    </div>
    <script>
    (function () {
      var t = document.getElementById('tanggal_keluar'), h = document.getElementById('hNotice');
      if (!t || !h) return;
      t.addEventListener('change', function () {
        if (!t.value) return;
        var diff = Math.round((new Date(t.value + 'T00:00:00') - new Date('<?= date('Y-m-d') ?>T00:00:00')) / 86400000);
        if (diff < 14) {
          h.style.color = 'var(--warn)';
          h.textContent = 'Pemberitahuan ' + diff + ' hari (< 14 hari): termasuk pemberitahuan mendadak.';
        } else {
          h.style.color = 'var(--ok)';
          h.textContent = 'Pemberitahuan ' + diff + ' hari memenuhi minimal 14 hari.';
        }
      });
    })();
    </script>
      <?php endif; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>
