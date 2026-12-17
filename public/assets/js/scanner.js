document.addEventListener('DOMContentLoaded', function () {
  var startButton = document.getElementById('start-scan');
  var stopButton = document.getElementById('stop-scan');
  var statusText = document.getElementById('scan-status');
  var form = document.getElementById('scan-form');
  var input = document.getElementById('code');
  var scanner = null;
  var running = false;
  var submitting = false;

  async function stopScanner() {
    if (!scanner || !running) return;
    try {
      await scanner.stop();
      scanner.clear();
    } catch (e) {
      // Kamera tetap dilepas oleh browser saat halaman ditutup.
    }
    running = false;
    startButton.disabled = false;
    stopButton.disabled = true;
  }

  startButton.addEventListener('click', async function () {
    if (running || typeof Html5Qrcode === 'undefined') {
      if (typeof Html5Qrcode === 'undefined') {
        statusText.textContent = 'Library scanner tidak berhasil dimuat. Gunakan kode manual.';
      }
      return;
    }

    try {
      scanner = new Html5Qrcode('qr-reader');
      await scanner.start(
        { facingMode: 'user' },
        { fps: 10, qrbox: { width: 250, height: 250 } },
        async function (decodedText) {
          if (submitting) return;
          submitting = true;
          input.value = decodedText;
          statusText.textContent = 'QR berhasil dibaca. Membuka peminjaman...';
          await stopScanner();
          form.submit();
        },
        function () {
          // Frame tanpa QR diabaikan.
        }
      );
      running = true;
      startButton.disabled = true;
      stopButton.disabled = false;
      statusText.textContent = 'Kamera aktif. Arahkan ke QR mahasiswa.';
    } catch (e) {
      running = false;
      statusText.textContent = 'Kamera tidak dapat diakses. Periksa izin browser atau gunakan kode manual.';
    }
  });

  stopButton.addEventListener('click', function () {
    stopScanner();
    statusText.textContent = 'Kamera dimatikan.';
  });

  window.addEventListener('beforeunload', stopScanner);
});
