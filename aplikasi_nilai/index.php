
<?php
session_start();

require_once "koneksi.php";
require_once "Mahasiswa.php";
require_once "Nilai.php";

$pesan = "";
$status = "";

// NOTIFIKASI
$notifikasi = [
    "simpan" => ["Data berhasil ditambahkan!", "success"],
    "edit" => ["Data berhasil diperbarui!", "success"],
    "hapus" => ["Data berhasil dihapus!", "success"],
    "gagal" => ["Terjadi kesalahan saat memproses data.", "error"],
    "invalid" => ["Mohon periksa kembali data yang dimasukkan.", "error"]
];

if (isset($_GET['status']) && isset($notifikasi[$_GET['status']])) {
    $pesan = $notifikasi[$_GET['status']][0];
    $status = $notifikasi[$_GET['status']][1];
}

// PROSES TAMBAH, EDIT, HAPUS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    try {

        if ($aksi === 'simpan' || $aksi === 'edit') {

            $nama = trim($_POST['nama'] ?? '');
            $nim = trim($_POST['nim'] ?? '');
            $tugas_input = $_POST['tugas'] ?? '';
            $ujian_input = $_POST['ujian'] ?? '';

            if (
                $nama === '' ||
                $nim === '' ||
                !is_numeric($tugas_input) ||
                !is_numeric($ujian_input) ||
                $tugas_input < 0 || $tugas_input > 100 ||
                $ujian_input < 0 || $ujian_input > 100
            ) {
                header("Location: index.php?status=invalid");
                exit;
            }

            $mahasiswa = new Mahasiswa($nama, $nim);

            $nilai = new Nilai($tugas_input, $ujian_input);

            $akhir = Nilai::hitungAkhir(
                $nilai->getTugas(),
                $nilai->getUjian()
            );

            $nama = $mahasiswa->getNama();
            $nim = $mahasiswa->getNim();

            $tugas = $nilai->getTugas();
            $ujian = $nilai->getUjian();

            $koneksi->begin_transaction();

            if ($aksi === 'simpan') {

                $stmt = $koneksi->prepare(
                    "INSERT INTO mahasiswa (nim, nama)
                     VALUES (?, ?)"
                );

                $stmt->bind_param("ss", $nim, $nama);
                $stmt->execute();

                $mahasiswa_id = $koneksi->insert_id;

                $stmt2 = $koneksi->prepare(
                    "INSERT INTO nilai
                    (mahasiswa_id, nilai_tugas, nilai_ujian, nilai_akhir)
                    VALUES (?, ?, ?, ?)"
                );

                $stmt2->bind_param(
                    "iddd",
                    $mahasiswa_id,
                    $tugas,
                    $ujian,
                    $akhir
                );

                $stmt2->execute();

                $koneksi->commit();

                header("Location: index.php?status=simpan");
                exit;

            } else {

                $id = (int) $_POST['id'];

                $stmt = $koneksi->prepare(
                    "SELECT mahasiswa_id FROM nilai WHERE id = ?"
                );

                $stmt->bind_param("i", $id);
                $stmt->execute();

                $hasil = $stmt->get_result()->fetch_assoc();

                if (!$hasil) {
                    throw new Exception("Data tidak ditemukan");
                }

                $mahasiswa_id = $hasil['mahasiswa_id'];

                $stmt = $koneksi->prepare(
                    "UPDATE mahasiswa
                     SET nim = ?, nama = ?
                     WHERE id = ?"
                );

                $stmt->bind_param("ssi", $nim, $nama, $mahasiswa_id);
                $stmt->execute();

                $stmt2 = $koneksi->prepare(
                    "UPDATE nilai
                     SET nilai_tugas = ?,
                         nilai_ujian = ?,
                         nilai_akhir = ?
                     WHERE id = ?"
                );

                $stmt2->bind_param(
                    "dddi",
                    $tugas,
                    $ujian,
                    $akhir,
                    $id
                );

                $stmt2->execute();

                $koneksi->commit();

                header("Location: index.php?status=edit");
                exit;
            }

        } elseif ($aksi === 'hapus') {

            $id = (int) ($_POST['id'] ?? 0);

            $koneksi->begin_transaction();

            $stmt = $koneksi->prepare(
                "SELECT mahasiswa_id FROM nilai WHERE id = ?"
            );

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $hasil = $stmt->get_result()->fetch_assoc();

            if (!$hasil) {
                throw new Exception("Data tidak ditemukan");
            }

            $mahasiswa_id = $hasil['mahasiswa_id'];

            // Hapus nilai terlebih dahulu
            $stmt = $koneksi->prepare(
                "DELETE FROM nilai WHERE id = ?"
            );

            $stmt->bind_param("i", $id);
            $stmt->execute();

            // Hapus mahasiswa jika tidak punya nilai lain
            $stmt = $koneksi->prepare(
                "SELECT COUNT(*) AS total
                 FROM nilai WHERE mahasiswa_id = ?"
            );

            $stmt->bind_param("i", $mahasiswa_id);
            $stmt->execute();

            $sisa = $stmt->get_result()->fetch_assoc()['total'];

            if ($sisa == 0) {
                $stmt = $koneksi->prepare(
                    "DELETE FROM mahasiswa WHERE id = ?"
                );

                $stmt->bind_param("i", $mahasiswa_id);
                $stmt->execute();
            }

            $koneksi->commit();

            header("Location: index.php?status=hapus");
            exit;
        }

    } catch (Throwable $e) {

        try {
            $koneksi->rollback();
        } catch (Throwable $ignored) {
        }

        header("Location: index.php?status=gagal");
        exit;
    }
}

// DATA UNTUK FORM EDIT
$editData = null;

if (isset($_GET['edit'])) {

    $id_edit = (int) $_GET['edit'];

    $stmt = $koneksi->prepare("
        SELECT nilai.id, mahasiswa.nama, mahasiswa.nim,
               nilai.nilai_tugas, nilai.nilai_ujian
        FROM nilai
        INNER JOIN mahasiswa
        ON mahasiswa.id = nilai.mahasiswa_id
        WHERE nilai.id = ?
    ");

    $stmt->bind_param("i", $id_edit);
    $stmt->execute();

    $editData = $stmt->get_result()->fetch_assoc();
}

// STATISTIK
$stat = $koneksi->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(AVG(nilai_akhir), 0) AS rata_rata
    FROM nilai
")->fetch_assoc();

$total_mahasiswa = $koneksi->query("
    SELECT COUNT(*) AS total FROM mahasiswa
")->fetch_assoc()['total'];

// DATA TABEL
$data = $koneksi->query("
    SELECT nilai.id AS nilai_id,
           mahasiswa.nama, mahasiswa.nim,
           nilai.nilai_tugas, nilai.nilai_ujian,
           nilai.nilai_akhir
    FROM mahasiswa
    INNER JOIN nilai
    ON mahasiswa.id = nilai.mahasiswa_id
    ORDER BY nilai.id DESC
");
?>

<!DOCTYPE html>
<html lang="id">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Aplikasi Nilai Mahasiswa</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #fff7fa;
    color: #444;
}

/* NAVBAR */

.navbar {
    background: white;
    padding: 17px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #f5dce7;
}

.logo {
    font-size: 20px;
    font-weight: bold;
    color: #d94683;
}

.logout {
    text-decoration: none;
    background: #ffe4ee;
    color: #c02666;
    padding: 10px 17px;
    border-radius: 7px;
    font-size: 13px;
}

.logout:hover {
    background: #fbcfe0;
}

/* CONTAINER */

.container {
    max-width: 1150px;
    margin: 35px auto;
    padding: 0 20px;
}

.heading {
    margin-bottom: 25px;
}

.heading h1 {
    font-size: 25px;
    margin-bottom: 8px;
    color: #71334f;
}

.heading p {
    color: #9b8490;
    font-size: 14px;
}

/* NOTIFIKASI */

.alert {
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 13px;
}

.success {
    background: #fce7f3;
    color: #9d174d;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

/* STATISTIK */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 10px;
    border: 1px solid #f3dce6;
}

.stat-card p {
    font-size: 13px;
    color: #9b8490;
    margin-bottom: 12px;
}

.stat-card h2 {
    font-size: 27px;
    color: #d94683;
}

/* FORM DAN TABEL */

.content {
    display: grid;
    grid-template-columns: 330px 1fr;
    gap: 20px;
    align-items: start;
}

.card {
    background: white;
    padding: 23px;
    border-radius: 10px;
    border: 1px solid #f3dce6;
}

.card h3 {
    font-size: 17px;
    margin-bottom: 7px;
    color: #71334f;
}

.description {
    color: #a18c96;
    font-size: 12px;
    margin-bottom: 22px;
}

/* INPUT */

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-size: 13px;
    margin-bottom: 8px;
    font-weight: 600;
    color: #70465a;
}

.form-group input {
    width: 100%;
    padding: 11px;
    border: 1px solid #ead6df;
    border-radius: 7px;
    font-size: 13px;
    outline: none;
}

.form-group input:focus {
    border-color: #e879a8;
    box-shadow: 0 0 0 3px #fce7f3;
}

.btn-simpan {
    width: 100%;
    padding: 12px;
    background: #e879a8;
    border: none;
    border-radius: 7px;
    color: white;
    font-size: 14px;
    cursor: pointer;
}

.btn-simpan:hover {
    background: #d94683;
}

.btn-batal {
    display: block;
    text-align: center;
    margin-top: 12px;
    color: #9d174d;
    text-decoration: none;
    font-size: 13px;
}

/* TABEL */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

th {
    background: #fff0f5;
    color: #91415f;
    text-align: left;
    padding: 13px 10px;
    white-space: nowrap;
}

td {
    padding: 13px 10px;
    border-bottom: 1px solid #f5e8ee;
}

.nilai {
    color: #d94683;
    font-weight: bold;
}

.empty {
    text-align: center;
    color: #a18c96;
    padding: 25px;
}

/* TOMBOL AKSI */

.aksi {
    display: flex;
    gap: 7px;
    align-items: center;
}

.btn-edit,
.btn-hapus {
    border: none;
    padding: 7px 10px;
    border-radius: 6px;
    font-size: 12px;
    text-decoration: none;
    cursor: pointer;
}

.btn-edit {
    background: #fce7f3;
    color: #be185d;
}

.btn-edit:hover {
    background: #fbcfe0;
}

.btn-hapus {
    background: #fee2e2;
    color: #dc2626;
}

.btn-hapus:hover {
    background: #fecaca;
}

footer {
    text-align: center;
    color: #b69ba8;
    font-size: 12px;
    padding: 30px 10px;
}

/* RESPONSIVE */

@media (max-width: 900px) {
    .content {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .stats {
        grid-template-columns: 1fr;
    }

    .navbar {
        padding: 16px 20px;
    }

    .heading h1 {
        font-size: 21px;
    }

    .container {
        margin-top: 25px;
    }
}
</style>

</head>

<body>

<!-- NAVBAR -->

<div class="navbar">
    <div class="logo">NilaiMahasiswa.</div>

    <a href="logout.php" class="logout"
       onclick="return confirm('Yakin ingin logout?')">
        Logout ↗
    </a>
</div>

<div class="container">

    <div class="heading">
        <h1>Dashboard</h1>
        <p>Selamat datang di Aplikasi Penghitung Nilai Mahasiswa.</p>
    </div>

    <!-- NOTIFIKASI -->

    <?php if ($pesan !== "") { ?>
        <div class="alert <?= $status ?>">
            <?= htmlspecialchars($pesan) ?>
        </div>
    <?php } ?>

    <!-- STATISTIK -->

    <div class="stats">

        <div class="stat-card">
            <p>Total Mahasiswa</p>
            <h2><?= $total_mahasiswa ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Data Nilai</p>
            <h2><?= $stat['total'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Rata-rata Nilai</p>
            <h2><?= number_format($stat['rata_rata'], 2) ?></h2>
        </div>

    </div>

    <div class="content">

        <!-- FORM -->

        <div class="card">

            <h3>
                <?= $editData ? "Edit Nilai Mahasiswa" : "Input Nilai Mahasiswa" ?>
            </h3>

            <p class="description">
                <?= $editData
                    ? "Ubah informasi mahasiswa dan nilainya."
                    : "Masukkan identitas dan nilai mahasiswa." ?>
            </p>

            <form method="POST">

                <input type="hidden"
                       name="aksi"
                       value="<?= $editData ? 'edit' : 'simpan' ?>">

                <?php if ($editData) { ?>
                    <input type="hidden" name="id"
                           value="<?= $editData['id'] ?>">
                <?php } ?>

                <div class="form-group">
                    <label>Nama Mahasiswa</label>

                    <input type="text"
                           name="nama"
                           placeholder="Masukkan nama mahasiswa"
                           value="<?= htmlspecialchars($editData['nama'] ?? '') ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>NIM</label>

                    <input type="text"
                           name="nim"
                           placeholder="Masukkan NIM"
                           value="<?= htmlspecialchars($editData['nim'] ?? '') ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>Nilai Tugas</label>

                    <input type="number"
                           name="tugas"
                           min="0"
                           max="100"
                           step="any"
                           placeholder="0 - 100"
                           value="<?= htmlspecialchars((string)($editData['nilai_tugas'] ?? '')) ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>Nilai Ujian</label>

                    <input type="number"
                           name="ujian"
                           min="0"
                           max="100"
                           step="any"
                           placeholder="0 - 100"
                           value="<?= htmlspecialchars((string)($editData['nilai_ujian'] ?? '')) ?>"
                           required>
                </div>

                <button type="submit" class="btn-simpan">
                    <?= $editData ? "Simpan Perubahan" : "+ Tambah Nilai" ?>
                </button>

                <?php if ($editData) { ?>
                    <a href="index.php" class="btn-batal">
                        Batal Edit
                    </a>
                <?php } ?>

            </form>

        </div>

        <!-- TABEL -->

        <div class="card">

            <h3>Daftar Nilai Mahasiswa</h3>

            <p class="description">
                Kelola data mahasiswa dan hasil perhitungan nilai.
            </p>

            <div class="table-wrapper">

                <table>

                    <tr>
                        <th>NIM</th>
                        <th>Nama</th>
                        <th>Tugas</th>
                        <th>Ujian</th>
                        <th>Nilai Akhir</th>
                        <th>Aksi</th>
                    </tr>

                    <?php if ($data->num_rows > 0) { ?>

                        <?php while ($row = $data->fetch_assoc()) { ?>

                            <tr>

                                <td>
                                    <?= htmlspecialchars($row['nim']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['nama']) ?>
                                </td>

                                <td>
                                    <?= $row['nilai_tugas'] ?>
                                </td>

                                <td>
                                    <?= $row['nilai_ujian'] ?>
                                </td>

                                <td class="nilai">
                                    <?= number_format($row['nilai_akhir'], 2) ?>
                                </td>

                                <td>
                                    <div class="aksi">

                                        <a class="btn-edit"
                                           href="index.php?edit=<?= $row['nilai_id'] ?>">
                                            Edit
                                        </a>

                                        <form method="POST"
                                              onsubmit="return confirm('Yakin ingin menghapus data ini?')">

                                            <input type="hidden"
                                                   name="aksi"
                                                   value="hapus">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?= $row['nilai_id'] ?>">

                                            <button type="submit"
                                                    class="btn-hapus">
                                                Hapus
                                            </button>

                                        </form>

                                    </div>
                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>
                            <td colspan="6" class="empty">
                                Belum ada data mahasiswa.
                            </td>
                        </tr>

                    <?php } ?>

                </table>

            </div>

        </div>

    </div>

</div>

<footer>
    Aplikasi Nilai Mahasiswa &copy; <?= date('Y') ?>
</footer>

</body>
</html>
