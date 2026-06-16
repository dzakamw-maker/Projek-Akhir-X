<?php
    class User {
        public $nama;
        public $poinMember = 0;

        private $noHp;

        public function setNoHp($noHp) {
            $noHp = trim($noHp);
            if (!preg_match('/^\d{10,13}$/', $noHp)) {
                throw new InvalidArgumentException("Nomor HP tidak valid. Harus 10–13 digit angka.");
            }
            $this->noHp = $noHp;
        }

        public function getNoHp() {
            return $this->noHp;
        }

        public function __construct($nama, $poinMember = 0) {
            $this->nama       = $nama;
            $this->poinMember = $poinMember;
        }

        public function poin($hargaFinal, $threshold = 10000) {
            if ($hargaFinal > $threshold) {
                $this->poinMember += 1;
            }
        }
    }

    class Menu {
        public $namaMenu;
        public $harga;

        public function __construct($namaMenu, $harga) {
            $this->namaMenu = $namaMenu;
            $this->harga    = $harga;
        }
    }

    class Kopi extends Menu {
        public $ukuran;

        public function __construct($namaMenu, $harga, $ukuran) {
            parent::__construct($namaMenu, $harga);
            $this->ukuran = $ukuran;
        }
    }

    class NonKopi extends Menu {
        public $rasa;

        public function __construct($namaMenu, $harga, $rasa) {
            parent::__construct($namaMenu, $harga);
            $this->rasa = $rasa;
        }
    }

    class Pesanan {
        public $daftarMenu = [];
        public $totalHarga = 0;

        public function tambahPesanan(Menu $menu) {
            $this->daftarMenu[] = $menu;
        }

        public function hitungTotal() {
            $this->totalHarga = 0;
            foreach ($this->daftarMenu as $menu) {
                $this->totalHarga += $menu->harga;
            }
            return $this->totalHarga;
        }

        public function gunakanVoucher(Voucher $voucher, $kodeInput) {
            if ($kodeInput === $voucher->kodeVoucher) {
                $diskon = ($voucher->diskon / 100) * $this->totalHarga;
                return $this->totalHarga - $diskon;
            }
            return null;
        }
    }

    class Voucher {
        public $kodeVoucher = "akusayangkamu";
        public $diskon      = 11;
    }

    $daftarKopi = [
        'americano'  => ['small' => 18000, 'regular' => 22000, 'large' => 27000],
        'latte'      => ['small' => 22000, 'regular' => 27000, 'large' => 32000],
        'cappuccino' => ['small' => 22000, 'regular' => 27000, 'large' => 32000],
        'espresso'   => ['small' => 15000, 'regular' => 18000, 'large' => 22000],
    ];

    $daftarNonKopi = [
        'matcha'    => ['original' => 25000, 'vanilla' => 27000, 'caramel' => 28000],
        'chocolate' => ['original' => 22000, 'vanilla' => 25000, 'caramel' => 26000],
        'taro'      => ['original' => 24000, 'vanilla' => 26000, 'caramel' => 27000],
    ];

    session_start();
    error_reporting(E_ALL);
    ini_set('display_errors', 1);

    if (!isset($_SESSION['riwayat']))    $_SESSION['riwayat']    = [];
    if (!isset($_SESSION['poinMember'])) $_SESSION['poinMember'] = [];


    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $aksi = $_POST['aksi'] ?? '';


        if ($aksi === 'pilih_jenis') {
            $jenis = $_POST['jenis'] ?? 'kopi';
            header("Location: " . $_SERVER['PHP_SELF'] . "?jenis=" . urlencode($jenis));
            exit();
        }

        if ($aksi === 'order') {
            $jenisOrder = trim($_POST['jenis']   ?? 'kopi');
            $noHp       = trim($_POST['nomor'] ?? '');
            $namaCust   = trim($_POST['nama']    ?? '');
            $namaMenu   = trim($_POST['menu']    ?? '');
            $ukuran     = trim($_POST['ukuran']  ?? '');
            $rasa       = trim($_POST['rasa']    ?? '');
            $kodeVou    = trim($_POST['voucher'] ?? '');

            if ($namaCust === '' || $namaMenu === '') {
                $_SESSION['errorMsg'] = "Nama customer dan menu wajib diisi.";
            } else {
                $poinSekarang = $_SESSION['poinMember'][strtolower($namaCust)] ?? 0;
                $user         = new User($namaCust, $poinSekarang);

                $pesanan = new Pesanan();
                $voucher = new Voucher();

                try {
                    $user->setNoHp($noHp);
                } catch (InvalidArgumentException $e) {
                    $_SESSION['errorMsg'] = $e->getMessage();
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit();
                }

                if ($jenisOrder === 'kopi') {
                    $harga  = $daftarKopi[$namaMenu][$ukuran]  ?? 0;
                    $menu   = new Kopi(ucfirst($namaMenu), $harga, $ukuran);
                    $detail = ucfirst($ukuran);
                } else {
                    $harga  = $daftarNonKopi[$namaMenu][$rasa] ?? 0;
                    $menu   = new NonKopi(ucfirst($namaMenu), $harga, $rasa);
                    $detail = ucfirst($rasa);
                }

                $pesanan->tambahPesanan($menu);
                $total = $pesanan->hitungTotal();

                $hargaFinal    = $total;
                $diskonNominal = 0;
                $voucherValid  = false;
                $voucherStatus = null;

                if ($kodeVou !== '') {
                    $hasilVoucher = $pesanan->gunakanVoucher($voucher, $kodeVou);
                    if ($hasilVoucher !== null) {
                        $diskonNominal = $total - $hasilVoucher;
                        $hargaFinal    = $hasilVoucher;
                        $voucherValid  = true;
                    } else {
                        $voucherStatus = "Kode voucher tidak valid.";
                    }
                }

                $poinSebelum = $user->poinMember;
                $user->poin($hargaFinal);
                $poinSesudah  = $user->poinMember;
                $dapatPoin    = $poinSesudah > $poinSebelum;

                $_SESSION['poinMember'][strtolower($namaCust)] = $poinSesudah;

                date_default_timezone_set('Asia/Jakarta');

                $_SESSION['summary'] = [
                    'nama'          => $namaCust,
                    'menu'          => ucfirst($namaMenu),
                    'jenis'         => $jenisOrder,
                    'detail'        => $detail,
                    'total'         => $total,
                    'voucherInput'  => $kodeVou,
                    'voucherValid'  => $voucherValid,
                    'voucherStatus' => $voucherStatus,
                    'diskon'        => $diskonNominal,
                    'hargaFinal'    => $hargaFinal,
                    'waktu'         => date('H:i:s'),
                    'poinSesudah'   => $poinSesudah,
                    'dapatPoin'     => $dapatPoin,
                    'noHp'          => $user->getNoHp(),
                ];

                $_SESSION['riwayat'][] = $_SESSION['summary'];
            }

            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        }

        if ($aksi === 'hapus') {
            $_SESSION['riwayat']    = [];
            $_SESSION['summary']    = null;
            $_SESSION['poinMember'] = [];
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        }
    }


    $jenisAktif = $_GET['jenis'] ?? 'kopi';

    $summary = $_SESSION['summary'] ?? null;
    unset($_SESSION['summary']);

    $errorMsg = $_SESSION['errorMsg'] ?? null;
    unset($_SESSION['errorMsg']);

    function rupiah($angka) {
        return 'Rp ' . number_format($angka, 0, ',', '.');
    }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KopiNesia</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<h1>Coffee System Modern UI</h1>
<br>

<?php if ($errorMsg): ?>
    <p><b>Error:</b> <?= htmlspecialchars($errorMsg) ?></p>
<?php endif; ?>

<form method="POST">
    <input type="hidden" name="aksi" value="pilih_jenis">
    <label>Jenis Minuman:</label>
    <select name="jenis">
        <option value="kopi"    <?= $jenisAktif === 'kopi'    ? 'selected' : '' ?>>Kopi</option>
        <option value="nonkopi" <?= $jenisAktif === 'nonkopi' ? 'selected' : '' ?>>Non-Kopi</option>
    </select>
    <button type="submit">Pilih</button>
</form>

<br>

<form method="POST">
    <input type="hidden" name="aksi" value="order">
    <input type="hidden" name="jenis" value="<?= htmlspecialchars($jenisAktif) ?>">

    <label>Nama Customer:</label><br>
    <input type="text" name="nama" placeholder="Contoh: Budi Santoso" required><br><br>

    <?php if ($jenisAktif === 'kopi'): ?>

        <label>Menu Kopi:</label><br>
        <select name="menu">
            <?php foreach ($daftarKopi as $namaK => $hargaArr): ?>
                <option value="<?= $namaK ?>"><?= ucfirst($namaK) ?></option>
            <?php endforeach; ?>
        </select><br><br>

        <label>Ukuran:</label><br>
        <select name="ukuran">
            <?php foreach (['small' => 'Small', 'regular' => 'Regular', 'large' => 'Large'] as $val => $lbl): ?>
                <option value="<?= $val ?>"><?= $lbl ?></option>
            <?php endforeach; ?>
        </select><br><br>

    <?php else: ?>

        <label>Menu Non-Kopi:</label><br>
        <select name="menu">
            <?php foreach ($daftarNonKopi as $namaNK => $hargaArr): ?>
                <option value="<?= $namaNK ?>"><?= ucfirst($namaNK) ?></option>
            <?php endforeach; ?>
        </select><br><br>

        <label>Rasa:</label><br>
        <select name="rasa">
            <?php foreach (['original' => 'Original', 'vanilla' => 'Vanilla', 'caramel' => 'Caramel'] as $val => $lbl): ?>
                <option value="<?= $val ?>"><?= $lbl ?></option>
            <?php endforeach; ?>
        </select><br><br>

    <?php endif; ?>

    <label>No HP:</label><br>
    <input type="number" name="nomor" placeholder="Masukkan No HP" required><br><br>

    <label>Kode Voucher (opsional):</label><br>
    <input type="text" name="voucher" placeholder="Masukkan kode voucher"><br><br>

    <button type="submit">ORDER</button>
</form>

<?php if ($summary): ?>
    <h2>Summary Pesanan</h2>

    <?php if ($summary['voucherStatus']): ?>
        <p><b>Voucher:</b> <?= htmlspecialchars($summary['voucherStatus']) ?></p>
    <?php endif; ?>

    <table border="1" cellpadding="6">
        <tr>
            <th>Customer</th>
            <td><?= htmlspecialchars($summary['nama']) ?></td>
        </tr>
        <tr>
            <th>No HP</th>
            <td><?= htmlspecialchars($summary['noHp']) ?></td>
        </tr>
        <tr>
            <th>Waktu</th>
            <td><?= $summary['waktu'] ?></td>
        </tr>
        <tr>
            <th>Menu</th>
            <td><?= htmlspecialchars($summary['menu']) ?></td>
        </tr>
        <tr>
            <th><?= $summary['jenis'] === 'kopi' ? 'Ukuran' : 'Rasa' ?></th>
            <td><?= htmlspecialchars($summary['detail']) ?></td>
        </tr>
        <tr>
            <th>Harga Normal</th>
            <td><?= rupiah($summary['total']) ?></td>
        </tr>
        <?php if ($summary['voucherValid']): ?>
            <tr>
                <th>Diskon Voucher (<?= htmlspecialchars($summary['voucherInput']) ?>)</th>
                <td>- <?= rupiah($summary['diskon']) ?></td>
            </tr>
        <?php endif; ?>
        <tr>
            <th>Total Bayar</th>
            <td><b><?= rupiah($summary['hargaFinal']) ?></b></td>
        </tr>
        <tr>
            <th>Poin Member</th>
            <td>
                <?= $summary['poinSesudah'] ?> poin
                <?php if ($summary['dapatPoin']): ?>
                    <b>(+1 poin didapat!)</b>
                <?php else: ?>
                    (tidak bertambah, pembelian &le; Rp 10.000)
                <?php endif; ?>
            </td>
        </tr>
    </table>
<?php endif; ?>

<h2>Riwayat Pesanan (<?= count($_SESSION['riwayat']) ?> order)</h2>

<?php if (!empty($_SESSION['riwayat'])): ?>
    <form method="POST">
        <input type="hidden" name="aksi" value="hapus">
        <button type="submit">Hapus Semua Riwayat</button>
    </form><br>

    <table border="1" cellpadding="6">
        <tr>
            <th>No</th>
            <th>Waktu</th>
            <th>Customer</th>
            <th>No HP</th>
            <th>Menu</th>
            <th>Ukuran / Rasa</th>
            <th>Harga Normal</th>
            <th>Diskon</th>
            <th>Total Bayar</th>
            <th>Poin Member</th>
        </tr>
        <?php
        $riwayatTerbalik = array_reverse($_SESSION['riwayat']);
        $no = count($riwayatTerbalik);
        foreach ($riwayatTerbalik as $r):
        ?>
            <tr>
                <td><?= $no-- ?></td>
                <td><?= $r['waktu'] ?></td>
                <td><?= htmlspecialchars($r['nama']) ?></td>
                <td><?= htmlspecialchars($r['noHp']) ?></td>
                <td><?= htmlspecialchars($r['menu']) ?></td>
                <td><?= htmlspecialchars($r['detail']) ?></td>
                <td><?= rupiah($r['total']) ?></td>
                <td><?= $r['voucherValid'] ? '- ' . rupiah($r['diskon']) : '-' ?></td>
                <td><b><?= rupiah($r['hargaFinal']) ?></b></td>
                <td>
                    <?= $r['poinSesudah'] ?> poin
                    <?= $r['dapatPoin'] ? '<b>(+1)</b>' : '' ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>

    <br>
    <h3>Rekap Poin Member</h3>
    <?php if (!empty($_SESSION['poinMember'])): ?>
        <table border="1" cellpadding="6">
            <tr>
                <th>Nama Customer</th>
                <th>Total Poin</th>
            </tr>
            <?php foreach ($_SESSION['poinMember'] as $nama => $poin): ?>
                <tr>
                    <td><?= htmlspecialchars(ucfirst($nama)) ?></td>
                    <td><?= $poin ?> poin</td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>

<?php else: ?>
    <p>Belum ada pesanan masuk.</p>
<?php endif; ?>
</body>
</html>