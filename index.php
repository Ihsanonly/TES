<?php
// mahakarya_peminjaman.php (REVISI FINAL DENGAN FIX ERROR POST/DELETE)

// =================================================================
// === BAGIAN 1: KONFIGURASI & LOGIKA BACKEND (THE BRAIN)
// =================================================================

// --- 1.1 Konfigurasi Database yang Aman ---
define('DB_HOST', 'localhost');
define('DB_NAME', 'peminjaman_device');
define('DB_USER', 'root');
define('DB_PASS', '');

class PeminjamanService {
    private static $pdo;

    private static function connect() {
        if (self::$pdo === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            try {
                // Perhatikan: jika error "Tidak dapat terhubung" muncul, coba cek kredensial database lo atau pastikan MySQL sudah running.
                self::$pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // Tampilkan pesan error koneksi hanya saat halaman diakses tanpa request AJAX
                if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !isset($_GET['action'])) {
                    // Fatal error message for initial load
                    die("Tidak dapat terhubung ke sistem. Silakan hubungi administrator.");
                } else {
                     // Kirim JSON error untuk request AJAX
                     self::sendJsonResponse(['status' => 'error', 'message' => 'Koneksi database gagal.'], 500);
                }
            }
        }
        return self::$pdo;
    }

    public static function getAllPeminjaman(): array {
        $sql = "SELECT s.id_santri, s.nama_santri, dt.type_name, s.keperluan 
                FROM santri s
                JOIN device_types dt ON s.device_type_id = dt.ID_type
                ORDER BY s.id_santri DESC";
        $stmt = self::connect()->query($sql);
        return $stmt->fetchAll();
    }

    public static function getDeviceTypes(): array {
        $stmt = self::connect()->query("SELECT ID_type, type_name FROM device_types ORDER BY type_name ASC");
        return $stmt->fetchAll();
    }

    public static function createPeminjaman(string $nama, int $deviceId, string $keperluan): bool {
        // Asumsi struktur tabel santri: (id_santri, nama_santri, device_type_id, keperluan)
        // Jika ada kolom lain seperti tanggal_pinjam/status, sesuaikan di sini dan di query di bawah.
        $sql = "INSERT INTO santri (nama_santri, device_type_id, keperluan) VALUES (:nama, :device_id, :keperluan)";
        try {
            $stmt = self::connect()->prepare($sql);
            $stmt->bindValue(':nama', $nama, PDO::PARAM_STR);
            $stmt->bindValue(':device_id', $deviceId, PDO::PARAM_INT);
            $stmt->bindValue(':keperluan', $keperluan, PDO::PARAM_STR);
            return $stmt->execute();
        } catch (PDOException $e) {
            if ($e->getCode() == '23000') {
                 throw new Exception("Jenis Device tidak valid! (Foreign Key Constraint)");
            }
            throw new Exception("Gagal menyimpan data ke database. Error: " . $e->getMessage());
        }
    }
    
    // --- FUNGSI PENGEMBALIAN (DELETE) ---
    public static function deletePeminjaman(int $id): bool {
        $sql = "DELETE FROM santri WHERE id_santri = :id";
        try {
            $stmt = self::connect()->prepare($sql);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            return $stmt->execute();
        } catch (PDOException $e) {
            throw new Exception("Gagal menghapus data dari database. Error: " . $e->getMessage());
        }
    }
    
    public static function sendJsonResponse(array $data, int $httpCode = 200) {
        header('Content-Type: application/json');
        http_response_code($httpCode);
        echo json_encode($data);
        exit;
    }
}

// --- 1.2 Router & Controller Sederhana ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Pengecekan Action
    if (isset($_GET['action']) && $_GET['action'] === 'delete') {
        // --- LOGIC PENGEMBALIAN (DELETE) ---
        try {
            // FIX ERROR: ID Santri wajib disertakan. 
            if (!isset($_POST['id']) || empty($_POST['id'])) {
                throw new Exception("ID Santri tidak ditemukan dalam permintaan hapus.");
            }
            $id_santri = filter_var($_POST['id'], FILTER_VALIDATE_INT);

            if ($id_santri === false) {
                 throw new Exception("ID Santri yang diterima tidak valid.");
            }

            PeminjamanService::deletePeminjaman($id_santri);
            
            PeminjamanService::sendJsonResponse([
                'status' => 'success', 
                'message' => 'Device berhasil dikembalikan!'
            ]);

        } catch (Exception $e) {
            PeminjamanService::sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()], 400);
        }
    } elseif (isset($_GET['action']) && $_GET['action'] === 'create') { 
        // --- FIX LOGIC PENAMBAHAN (CREATE) ---
        try {
            if (empty($_POST['nama_santri']) || empty($_POST['device_type_id']) || empty($_POST['keperluan'])) {
                throw new Exception("Semua field wajib diisi!");
            }

            $nama_santri = filter_var(trim($_POST['nama_santri']), FILTER_SANITIZE_STRING);
            // FIX: Pastikan nama input di form (device_type_id) sama dengan di backend
            $device_type_id = filter_var($_POST['device_type_id'], FILTER_VALIDATE_INT); 
            $keperluan = filter_var(trim($_POST['keperluan']), FILTER_SANITIZE_STRING);

            if ($device_type_id === false) {
                 throw new Exception("ID Device tidak valid. Pilih device dari daftar.");
            }

            PeminjamanService::createPeminjaman($nama_santri, $device_type_id, $keperluan);
            
            PeminjamanService::sendJsonResponse([
                'status' => 'success', 
                'message' => 'Data peminjaman berhasil ditambahkan!'
            ]);

        } catch (Exception $e) {
            PeminjamanService::sendJsonResponse(['status' => 'error', 'message' => $e->getMessage()], 400);
        }
    }
    // Jika ada request POST yang tidak memiliki action=delete atau action=create, biarkan kosong.
}

// --- 1.3 Ambil Data Awal untuk Render Halaman ---
try {
    $device_types = PeminjamanService::getDeviceTypes();
    $peminjaman_list = PeminjamanService::getAllPeminjaman();
} catch (Exception $e) {
    // Tampilkan error jika koneksi gagal saat load halaman
    die("Tidak dapat terhubung ke sistem. Silakan hubungi administrator.");
}

// =================================================================
// === BAGIAN 2: TAMPILAN FRONTEND (HTML, CSS, JS - THE BEAUTY)
// =================================================================
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Peminjaman Device - Masterpiece Edition</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&display=swap');
        
        :root {
            --primary-color: #0d6efd;
            --light-gray: #f8f9fa;
            --dark-text: #212529;
            --border-radius: 0.5rem;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--light-gray);
            color: var(--dark-text);
        }

        .header-title {
            font-weight: 700;
            color: var(--primary-color);
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.12);
        }

        .form-control:focus, .form-select:focus {
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
            border-color: var(--primary-color);
        }
        
        .btn-primary {
            transition: background-color 0.2s ease-in-out;
        }
        
        .table {
            border-collapse: separate;
            border-spacing: 0 8px;
        }

        .table thead th {
            background-color: transparent;
            border: none;
            color: #6c757d;
            font-weight: 500;
            text-transform: uppercase;
            font-size: 0.8rem;
        }
        
        .table tbody tr {
            background-color: #fff;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-radius: var(--border-radius);
        }

        .table tbody td {
            border: none;
            padding: 1.2rem;
        }
        
        .table tbody tr td:first-child {
            border-top-left-radius: var(--border-radius);
            border-bottom-left-radius: var(--border-radius);
        }
        .table tbody tr td:last-child {
            border-top-right-radius: var(--border-radius);
            border-bottom-right-radius: var(--border-radius);
        }

        .icon-device {
            font-size: 1.2rem;
            color: var(--primary-color);
        }

    </style>
</head>
<body>
    <div class="container my-5">
        <header class="text-center mb-5">
            <h1 class="header-title"><i class="fas fa-satellite-dish me-2"></i> Device Lending Platform</h1>
            <p class="text-muted">A masterpiece of engineering and design.</p>
        </header>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-body p-4">
                        <h5 class="card-title fw-bold text-primary mb-3"><i class="fas fa-plus-circle me-2"></i>Tambah Peminjaman Baru</h5>
                        <form id="peminjamanForm" novalidate>
                            <div class="mb-3">
                                <label for="nama_santri" class="form-label">Nama Santri</label>
                                <input type="text" class="form-control" id="nama_santri" name="nama_santri" required>
                            </div>
                            <div class="mb-3">
                                <label for="device_type_id" class="form-label">Jenis Device</label>
                                <select class="form-select" id="device_type_id" name="device_type_id" required>
                                    <option value="" selected disabled>-- Pilih Device --</option>
                                    <?php foreach ($device_types as $device): ?>
                                        <option value="<?= (int)$device['ID_type']; ?>"><?= htmlspecialchars($device['type_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="keperluan" class="form-label">Keperluan</label>
                                <textarea class="form-control" id="keperluan" name="keperluan" rows="3" required></textarea>
                            </div>
                            <button type="submit" id="submitBtn" class="btn btn-primary w-100 fw-bold py-2">
                                <i class="fas fa-paper-plane me-2"></i> Kirim Data
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card">
                    <div class="card-body p-4">
                        <h5 class="card-title fw-bold text-primary mb-3"><i class="fas fa-list-alt me-2"></i>Log Peminjaman Saat Ini</h5>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nama Santri</th>
                                        <th>Jenis Device</th>
                                        <th>Keperluan</th>
                                        <th>Aksi</th> </tr>
                                </thead>
                                <tbody id="peminjamanTableBody">
                                    <?php if (empty($peminjaman_list)): ?>
                                        <tr id="no-data-row"><td colspan="4" class="text-center text-muted p-5">Belum ada data peminjaman.</td></tr>
                                    <?php else: ?>
                                        <?php foreach($peminjaman_list as $peminjaman): ?>
                                            <?php
                                                $iconClass = 'fa-question-circle';
                                                $deviceName = strtolower($peminjaman['type_name']);
                                                if (strpos($deviceName, 'laptop') !== false) $iconClass = 'fa-laptop';
                                                if (strpos($deviceName, 'hp') !== false || strpos($deviceName, 'mobile') !== false) $iconClass = 'fa-mobile-alt';
                                            ?>
                                            <tr class="align-middle" data-id="<?= htmlspecialchars($peminjaman['id_santri']); ?>">
                                                <td><strong><?= htmlspecialchars($peminjaman['nama_santri']); ?></strong></td>
                                                <td><i class="fas <?= $iconClass; ?> me-2 icon-device"></i><?= htmlspecialchars($peminjaman['type_name']); ?></td>
                                                <td><?= htmlspecialchars($peminjaman['keperluan']); ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-danger btn-kembalikan" data-id="<?= htmlspecialchars($peminjaman['id_santri']); ?>">
                                                        <i class="fas fa-undo-alt"></i> Kembalikan
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        const sanitizeHTML = (str) => {
            const temp = document.createElement('div');
            temp.textContent = str;
            return temp.innerHTML;
        };

        const renderTableRow = (peminjaman) => {
            const sanitizedNama = sanitizeHTML(peminjaman.nama_santri);
            const sanitizedDevice = sanitizeHTML(peminjaman.type_name);
            const sanitizedKeperluan = sanitizeHTML(peminjaman.keperluan);
            const santriId = peminjaman.id_santri; 

            let iconClass = 'fa-question-circle';
            const deviceName = sanitizedDevice.toLowerCase();
            if (deviceName.includes('laptop')) iconClass = 'fa-laptop';
            if (deviceName.includes('hp') || deviceName.includes('mobile')) iconClass = 'fa-mobile-alt';

            return `
                <tr class="align-middle" data-id="${santriId}">
                    <td><strong>${sanitizedNama}</strong></td>
                    <td><i class="fas ${iconClass} me-2 icon-device"></i>${sanitizedDevice}</td>
                    <td>${sanitizedKeperluan}</td>
                    <td>
                        <button type="button" class="btn btn-sm btn-danger btn-kembalikan" data-id="${santriId}">
                            <i class="fas fa-undo-alt"></i> Kembalikan
                        </button>
                    </td>
                </tr>`;
        };
        
        // FUNGSI UNTUK MENGHAPUS DATA
        const deletePeminjaman = async (id, rowElement) => { 
             Swal.fire({
                 title: 'Yakin dikembalikan?',
                 text: "Data peminjaman ini akan dihapus permanen!",
                 icon: 'warning',
                 showCancelButton: true,
                 confirmButtonColor: '#d33',
                 cancelButtonColor: '#6c757d',
                 confirmButtonText: 'Ya, Kembalikan!'
            }).then(async (result) => {
                if (result.isConfirmed) {
                     try {
                         const formData = new FormData();
                         formData.append('id', id); // Kirim ID santri ke backend
                         
                         // Kirim request POST ke action=delete
                         const response = await fetch('?action=delete', { 
                             method: 'POST',
                             body: formData,
                         });

                         const resultJson = await response.json();

                         if (!response.ok) {
                             throw new Error(resultJson.message || 'Gagal menghapus data.');
                         }
                         
                         rowElement.remove(); // Hapus baris dari DOM

                         // Cek dan tampilkan pesan 'Belum ada data' jika tabel kosong
                         const tableBody = document.getElementById('peminjamanTableBody');
                         if(tableBody.children.length === 0) {
                             tableBody.innerHTML = '<tr id="no-data-row"><td colspan="4" class="text-center text-muted p-5">Belum ada data peminjaman.</td></tr>';
                         }
                         
                         Swal.fire('Dikembalikan!', resultJson.message, 'success');

                     } catch (error) {
                         Swal.fire('Gagal!', error.message, 'error');
                     }
                }
            });
        };
        
        // FUNGSI UNTUK MENGATUR LISTENER TOMBOL KEMBALIKAN
        const addKembalikanListeners = () => { 
             document.querySelectorAll('.btn-kembalikan').forEach(btn => {
                 btn.addEventListener('click', (e) => {
                     const id = parseInt(e.currentTarget.dataset.id);
                     const row = e.currentTarget.closest('tr');
                     deletePeminjaman(id, row);
                 });
             });
        };
        // Fungsi refreshTable tidak diperlukan lagi karena kita akan reload halaman setelah berhasil submit.

        document.addEventListener('DOMContentLoaded', () => {
            const peminjamanForm = document.getElementById('peminjamanForm');
            const submitBtn = document.getElementById('submitBtn');
            // const tableBody = document.getElementById('peminjamanTableBody'); // Tidak dipakai karena reload

            // Inisialisasi listener untuk tombol kembalikan yang sudah ada saat halaman di-load
            addKembalikanListeners(); 
            

            peminjamanForm.addEventListener('submit', async (e) => {
                e.preventDefault();

                const originalButtonContent = submitBtn.innerHTML;
                submitBtn.disabled = true;
                submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Mengirim...`;

                try {
                    const formData = new FormData(peminjamanForm);
                    
                    // FIX PENTING: Ubah URL agar request POST penambahan data memiliki action=create
                    const response = await fetch('?action=create', { 
                        method: 'POST',
                        body: formData,
                    });

                    const result = await response.json();

                    if (!response.ok) {
                        throw new Error(result.message || 'Terjadi kesalahan pada server.');
                    }

                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil!',
                        text: result.message,
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        // FIX PENTING: Reload halaman setelah berhasil submit untuk mendapatkan ID santri yang benar dari DB.
                        window.location.reload(); 
                    });
                    
                } catch (error) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: error.message,
                    });
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalButtonContent;
                }
            });
        });
    </script>
</body>
</html>