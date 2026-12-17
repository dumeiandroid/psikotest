<?php
declare(strict_types=1);

/* =======================================================
   KONFIGURASI
   ======================================================= */

// Lokasi file ini : htdocs/GitHub/psikotest/soal/index.php
// Folder data     : htdocs/GitHub/cipta.my.id (dua tingkat di atas folder ini)
$BASE_DIR    = dirname(__DIR__, 2) . '/cipta.my.id';
$CONFIG_FILE = $BASE_DIR . '/tabs.json';

// API untuk SQL Viewer
$API_URL   = 'https://lidan-co-id.pages.dev/api/contacts_filter_dinamis7';
$API_KEY   = 'admin';   // header X-Custom-Auth
$API_TABLE = 'soal';    // x_01 = nama file, x_02 = folder, x_03 = isi JSON
$API_TABLE_PENELITIAN = 'soal_penelitian';   // tabel ke-3 untuk tab "SQL soal penelitian" (tanpa tombol transfer)
$API_TABLE_SOAL1 = 'soal1';   // tabel ke-2 untuk tab "SQL Viewer soal1" (tanpa tombol transfer)

$defaultFolders = [
    'psikotest',
    'psikotest/simpel',
    'psikotest/simpel1',
    'psikotest/simpel2',
    'psikotest/simpel3',
    'psikotest/simpel_new',
    'who',
    'who1',
    'who1a',
    'who2',
];

if (is_file($CONFIG_FILE)) {
    $decoded = json_decode((string)file_get_contents($CONFIG_FILE), true);
    $folders = is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded))) : $defaultFolders;
} else {
    $folders = $defaultFolders;
}

/* =======================================================
   HELPER
   ======================================================= */

function safeFilePath(string $folder, string $filename, string $baseDir, array $allowed): ?string {
    if (!in_array($folder, $allowed, true)) return null;
    if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'txt') return null;

    $folderPath = realpath($baseDir . DIRECTORY_SEPARATOR . $folder);
    if ($folderPath === false || !is_dir($folderPath)) return null;

    $filePath = realpath($folderPath . DIRECTORY_SEPARATOR . $filename);
    if ($filePath === false || !is_file($filePath)) return null;

    if (strpos($filePath, $folderPath . DIRECTORY_SEPARATOR) !== 0) return null;

    return $filePath;
}

function previewFirst($content, int $len = 50): string {
    if (function_exists('mb_substr')) {
        $s = mb_substr($content, 0, $len, 'UTF-8');
    } else {
        $s = substr($content, 0, $len);
    }
    return trim((string)preg_replace('/\s+/u', ' ', $s));
}

function extractTitle(string $content): string {
    $content = trim($content);
    if ($content === '') return '';

    $data = json_decode($content, true);
    if (!is_array($data)) return '';

    if (isset($data['meta']['title']) && is_string($data['meta']['title'])) {
        return $data['meta']['title'];
    }
    if (isset($data['title']) && is_string($data['title'])) {
        return $data['title'];
    }
    return '';
}

/* =======================================================
   ENDPOINT AJAX
   ======================================================= */

// 1. Endpoint: Simpan / Edit file
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $folder   = (string)($_POST['folder'] ?? '');
    $filename = (string)($_POST['file']   ?? '');
    $content  = (string)($_POST['content'] ?? '');
    
    $path = safeFilePath($folder, $filename, $BASE_DIR, $folders);

    if ($path === null) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'File tidak diizinkan atau tidak ditemukan.']);
        exit;
    }

    if (!is_writable($path)) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'File tidak memiliki izin tulis (writable).']);
        exit;
    }

    @file_put_contents($path, $content);

    $newTitle = extractTitle($content);
    $newPreview = previewFirst($content, 50);
    $newSearch = strtolower($filename . ' ' . $newTitle . ' ' . $newPreview);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'  => 'success',
        'title'   => $newTitle,
        'preview' => $newPreview,
        'search'  => $newSearch
    ]);
    exit;
}

// 2. Endpoint: Tambah file baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $folder   = (string)($_POST['folder'] ?? '');
    $filename = trim((string)($_POST['filename'] ?? ''));
    $content  = (string)($_POST['content'] ?? '');

    if (!in_array($folder, $folders, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Folder tidak valid.']); exit;
    }
    
    if ($filename === '') {
        echo json_encode(['status' => 'error', 'message' => 'Nama file tidak boleh kosong.']); exit;
    }

    // Pastikan berekstensi .txt
    if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'txt') {
        $filename .= '.txt';
    }

    // Cegah path traversal
    $filename = basename($filename);

    $folderPath = realpath($BASE_DIR . DIRECTORY_SEPARATOR . $folder);
    if ($folderPath === false || !is_dir($folderPath)) {
        echo json_encode(['status' => 'error', 'message' => 'Folder fisik tidak ditemukan.']); exit;
    }

    $targetPath = $folderPath . DIRECTORY_SEPARATOR . $filename;

    if (file_exists($targetPath)) {
        echo json_encode(['status' => 'error', 'message' => 'File dengan nama tersebut sudah ada.']); exit;
    }

    if (!is_writable($folderPath)) {
        echo json_encode(['status' => 'error', 'message' => 'Folder tidak memiliki izin tulis.']); exit;
    }

    @file_put_contents($targetPath, $content);

    $newTitle = extractTitle($content);
    $newPreview = previewFirst($content, 50);
    $newSearch = strtolower($filename . ' ' . $newTitle . ' ' . $newPreview);

    echo json_encode([
        'status'   => 'success',
        'filename' => $filename,
        'title'    => $newTitle,
        'preview'  => $newPreview,
        'search'   => $newSearch
    ]);
    exit;
}

// 2b. Endpoint: Buat / timpa file dari data SQL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'from_sql') {
    header('Content-Type: application/json; charset=utf-8');
    $folder    = (string)($_POST['folder'] ?? '');
    $filename  = trim((string)($_POST['filename'] ?? ''));
    $content   = (string)($_POST['content'] ?? '');
    $overwrite = ($_POST['overwrite'] ?? '') === '1';

    if (!in_array($folder, $folders, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Folder tidak valid.']); exit;
    }
    if ($filename === '' || preg_match('/[\\\\\/:*?"<>|\x00-\x1F]/', $filename)) {
        echo json_encode(['status' => 'error', 'message' => 'Nama file kosong atau mengandung karakter terlarang.']); exit;
    }
    if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'txt') $filename .= '.txt';

    $folderPath = realpath($BASE_DIR . DIRECTORY_SEPARATOR . $folder);
    if ($folderPath === false || !is_dir($folderPath)) {
        echo json_encode(['status' => 'error', 'message' => 'Folder fisik tidak ditemukan.']); exit;
    }

    $target = $folderPath . DIRECTORY_SEPARATOR . $filename;
    $exists = file_exists($target);

    // File sudah ada dan belum dikonfirmasi: jangan sentuh, minta konfirmasi
    if ($exists && !$overwrite) {
        $same = str_replace("\r\n", "\n", (string)file_get_contents($target)) === str_replace("\r\n", "\n", $content);
        echo json_encode(['status' => 'exists', 'filename' => $filename, 'same' => $same]); exit;
    }
    // Pakai ejaan nama yang sudah ada di disk (Windows tidak membedakan huruf besar/kecil)
    if ($exists) $filename = basename((string)realpath($target));

    if (!is_writable($exists ? $target : $folderPath) || @file_put_contents($target, $content) === false) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menulis file (cek izin tulis).']); exit;
    }

    $title   = extractTitle($content);
    $preview = previewFirst($content, 50);
    echo json_encode([
        'status' => 'success', 'filename' => $filename, 'title' => $title, 'preview' => $preview,
        'search' => strtolower($filename . ' ' . $title . ' ' . $preview)
    ]);
    exit;
}

// 3. Endpoint: Hapus file
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $folder   = (string)($_POST['folder'] ?? '');
    $filename = (string)($_POST['file']   ?? '');

    $path = safeFilePath($folder, $filename, $BASE_DIR, $folders);

    if ($path === null) {
        echo json_encode(['status' => 'error', 'message' => 'File tidak valid atau tidak ditemukan.']); exit;
    }

    if (!is_writable($path)) {
        echo json_encode(['status' => 'error', 'message' => 'File tidak bisa dihapus (permission denied).']); exit;
    }

    if (@unlink($path)) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus file.']);
    }
    exit;
}

// 4. Endpoint: Baca file (popup)
if (($_GET['action'] ?? '') === 'file') {
    $folder   = (string)($_GET['folder'] ?? '');
    $filename = (string)($_GET['file']   ?? '');
    $path     = safeFilePath($folder, $filename, $BASE_DIR, $folders);

    if ($path === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'File tidak ditemukan atau tidak diizinkan.';
        exit;
    }

    header('Content-Type: text/plain; charset=utf-8');
    readfile($path);
    exit;
}

/* =======================================================
   AMBIL DAFTAR FILE .TXT PER FOLDER
   ======================================================= */

$filesByFolder = [];
foreach ($folders as $folder) {
    $list = [];
    $dir  = $BASE_DIR . DIRECTORY_SEPARATOR . $folder;
    if (is_dir($dir)) {
        foreach (new DirectoryIterator($dir) as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'txt') {
                $list[] = $f->getFilename();
            }
        }
        sort($list, SORT_NATURAL | SORT_FLAG_CASE);
    }
    $filesByFolder[$folder] = $list;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>File Viewer</title>
<style>
    body { font-family: system-ui, Arial, sans-serif; margin: 20px; color: #222; }
    h2   { margin: 0 0 16px; }
    .tabs { display: flex; flex-wrap: wrap; gap: 4px; border-bottom: 2px solid #ccc; }
    .tab-btn {
        padding: 8px 14px; border: 1px solid #ccc; border-bottom: none;
        background: #f1f1f1; cursor: pointer; border-radius: 6px 6px 0 0;
        font-size: 14px;
    }
    .tab-btn.active { background: #fff; font-weight: 600; }
    .tab-panel { display: none; padding: 12px; border: 1px solid #ccc; border-top: none; }
    .tab-panel.active { display: block; }

    .toolbar { display: flex; justify-content: space-between; margin-bottom: 10px; flex-wrap: wrap; gap: 10px; }
    .search-box {
        flex: 1; max-width: 380px; padding: 8px 12px;
        border: 1px solid #ccc; border-radius: 6px; font-size: 14px;
    }
    .folder-path { flex: 1; align-self: center; text-align: center; font-size: 13px; color: #555; word-break: break-all; }
    .btn-add {
        background: #06c; color: #fff; border: none; border-radius: 6px;
        padding: 8px 16px; font-size: 14px; cursor: pointer; font-weight: 600;
    }
    .btn-add:hover { background: #0050a0; }

    table { border-collapse: collapse; width: 100%; font-size: 14px; }
    th, td { border: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; }
    th { background: #f5f5f5; }
    td.content { cursor: pointer; color: #06c; }
    td.content:hover { text-decoration: underline; }
    .empty { color: #999; font-style: italic; padding: 8px 0; }
    .no-result { color: #b00; font-style: italic; padding: 8px 0; display: none; }

    .btn-delete {
        background: none; border: none; color: #d00; cursor: pointer; font-size: 16px;
    }
    .btn-delete:hover { color: #f00; text-decoration: underline; }

    /* Modal General */
    .modal-backdrop {
        position: fixed; inset: 0; background: rgba(0,0,0,.5);
        display: none; align-items: center; justify-content: center; z-index: 1000;
    }
    .modal-backdrop.show { display: flex; }
    .modal {
        background: #fff; width: 90%; max-width: 820px; max-height: 85vh;
        display: flex; flex-direction: column; border-radius: 8px; overflow: hidden;
        box-shadow: 0 20px 60px rgba(0,0,0,.3);
    }
    .modal-header {
        padding: 12px 16px; border-bottom: 1px solid #ddd;
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
    }
    .modal-header strong { word-break: break-all; }
    .modal-actions { display: flex; gap: 8px; align-items: center; }
    .modal-actions button {
        background: none; border: none; font-size: 18px; cursor: pointer;
        padding: 4px 6px; border-radius: 4px; line-height: 1; transition: background 0.2s;
    }
    .modal-actions button:hover { background: #eee; }
    .modal-actions button:disabled { opacity: 0.5; cursor: not-allowed; }
    .modal-body {
        padding: 16px; overflow: auto;
        font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 13px;
        flex: 1; display: flex; flex-direction: column;
    }
    .modal-body .content-view { white-space: pre-wrap; word-wrap: break-word; }
    .modal-body textarea {
        flex: 1; width: 100%; min-height: 300px;
        border: 1px solid #ccc; padding: 10px; border-radius: 4px;
        font-family: inherit; font-size: inherit; resize: none; outline: none;
    }
    .modal-body textarea:focus { border-color: #06c; }
    .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; line-height: 1; }

    /* Form di Modal Tambah */
    .form-group { margin-bottom: 12px; display: flex; flex-direction: column; font-family: system-ui, sans-serif; }
    .form-group label { margin-bottom: 4px; font-weight: 600; font-size: 14px; }
    .form-group input[type="text"] { padding: 8px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }
    .modal-footer { padding: 12px 16px; border-top: 1px solid #ddd; display: flex; justify-content: flex-end; gap: 8px; }
    .btn-primary, .btn-secondary, .btn-danger { padding: 8px 16px; border: none; border-radius: 4px; cursor: pointer; font-weight: 600; }
    .btn-primary { background: #06c; color: #fff; }
    .btn-secondary { background: #eee; color: #333; }
    .btn-danger { background: #d00; color: #fff; }
    .btn-primary:disabled, .btn-danger:disabled { opacity: 0.5; cursor: not-allowed; }

    /* Tab utama */
    .main-tabs { display: flex; gap: 6px; margin-bottom: 16px; }
    .main-tab {
        padding: 10px 20px; border: 1px solid #ccc; border-radius: 6px;
        background: #f1f1f1; cursor: pointer; font-size: 14px; font-weight: 600;
    }
    .main-tab.active { background: #06c; border-color: #06c; color: #fff; }
    .view { display: none; }
    .view.active { display: block; }

    .btn-transfer {
        background: #fff; border: 1px solid #06c; color: #06c; border-radius: 4px;
        cursor: pointer; font-size: 12px; font-weight: 600; padding: 3px 8px; white-space: nowrap;
    }
    .btn-transfer:hover { background: #06c; color: #fff; }
    .btn-transfer:disabled { opacity: .5; cursor: wait; }
    td.actions { text-align: center; white-space: nowrap; }

    /* Dialog konfirmasi duplikat */
    #modal-confirm { z-index: 1100; }
    #modal-confirm .modal-body { display: block; font-family: system-ui, sans-serif; font-size: 14px; }
    #modal-confirm input[type="text"], #modal-confirm select {
        width: 100%; box-sizing: border-box; padding: 8px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px;
    }
    #modal-confirm label { display: block; font-weight: 600; margin: 12px 0 4px; }
    .modal-footer { flex-wrap: wrap; }
    .toast {
        position: fixed; right: 20px; bottom: 20px; background: #1a7f37; color: #fff;
        padding: 10px 16px; border-radius: 6px; font-size: 14px; display: none; z-index: 1200;
    }
    .check-row, .check-all { width: 16px; height: 16px; vertical-align: middle; cursor: pointer; margin: 0 6px 0 0; }
    .btn-bulk {
        background: #1a7f37; color: #fff; border: none; border-radius: 6px;
        padding: 8px 14px; font-size: 14px; cursor: pointer; font-weight: 600;
    }
    .btn-bulk:disabled { opacity: .45; cursor: not-allowed; }
    #modal-progress { z-index: 1050; }
    #modal-progress .modal { max-width: 420px; padding: 20px; text-align: center; font-weight: 600; }
</style>
</head>
<body>

<div class="main-tabs">
    <button class="main-tab active" data-view="view-file">📁 File Viewer</button>
    <button class="main-tab" data-view="view-sql">🗄️ SQL Viewer</button>
    <button class="main-tab" data-view="view-sql" data-table="<?= htmlspecialchars($API_TABLE_SOAL1, ENT_QUOTES, 'UTF-8') ?>">🗄️ SQL Viewer soal1</button>
    <button class="main-tab" data-view="view-sql" data-table="<?= htmlspecialchars($API_TABLE_PENELITIAN, ENT_QUOTES, 'UTF-8') ?>">🗄️ SQL soal penelitian</button>
</div>

<div class="view active" id="view-file">
<h2>📁 File Viewer</h2>

<div class="tabs" id="tabs">
    <?php foreach ($folders as $i => $folder): ?>
        <button class="tab-btn<?= $i === 0 ? ' active' : '' ?>"
                data-target="panel-<?= $i ?>" data-label="<?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?><?= count($filesByFolder[$folder] ?? []) > 0 ? ' (' . count($filesByFolder[$folder]) . ')' : '' ?></button>
    <?php endforeach; ?>
</div>

<?php foreach ($folders as $i => $folder): ?>
    <?php $files = $filesByFolder[$folder] ?? []; ?>
    <div class="tab-panel<?= $i === 0 ? ' active' : '' ?>" id="panel-<?= $i ?>" data-folder="<?= htmlspecialchars($folder) ?>">

        <div class="toolbar">
            <input type="text" class="search-box" placeholder="Cari nama file / title / isi…" autocomplete="off">
            <?php $fullPath = realpath($BASE_DIR . DIRECTORY_SEPARATOR . $folder); ?>
            <div class="folder-path">
                <?php if ($fullPath !== false): ?>
                    File berada di <?= htmlspecialchars($fullPath, ENT_QUOTES, 'UTF-8') ?>
                <?php else: ?>
                    Folder tidak ditemukan
                <?php endif; ?>
            </div>
            <button class="btn-bulk" disabled onclick="bulkFileToSql(this)">➜ SQL (0)</button>
            <button class="btn-add" onclick="openAddModal('<?= htmlspecialchars($folder) ?>')">+ Tambah File</button>
        </div>

        <?php if (empty($files)): ?>
            <div class="empty" style="display:block;">Tidak ada file <code>.txt</code> di folder <code><?= htmlspecialchars($folder) ?></code></div>
            <table style="display:none;">
        <?php else: ?>
            <div class="empty" style="display:none;"></div>
            <table>
        <?php endif; ?>
                <thead>
                    <tr>
                        <th style="width:50px">No</th>
                        <th style="width:20%">Nama File</th>
                        <th style="width:25%">Title</th>
                        <th>Isi (50 karakter pertama)</th>
                        <th style="width:140px; text-align:center;"><input type="checkbox" class="check-all" title="Pilih semua"> Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($files as $n => $file):
                    $path    = $BASE_DIR . DIRECTORY_SEPARATOR . $folder . DIRECTORY_SEPARATOR . $file;
                    $raw     = (string)@file_get_contents($path);
                    $title   = extractTitle($raw);
                    $preview = previewFirst($raw, 50);
                    $haystack = strtolower($file . ' ' . $title . ' ' . $preview);
                ?>
                    <tr data-search="<?= htmlspecialchars($haystack, ENT_QUOTES, 'UTF-8') ?>" data-filename="<?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?>">
                        <td class="col-no"><?= $n + 1 ?></td>
                        <td><?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="col-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="content col-content"
                            data-folder="<?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>"
                            data-file="<?= htmlspecialchars($file,   ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                        </td>
                        <td class="actions">
                            <input type="checkbox" class="check-row" title="Pilih untuk transfer massal">
                            <button class="btn-transfer" title="Transfer file ke SQL" onclick="fileToSql(this)">➜ SQL</button>
                            <button class="btn-delete" title="Hapus file" onclick="openDeleteModal(this)">🗑️</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="no-result">Tidak ada baris yang cocok dengan pencarian.</div>
    </div>
<?php endforeach; ?>
</div><!-- /view-file -->

<!-- SQL VIEWER -->
<div class="view" id="view-sql">
    <h2 id="sql-heading">🗄️ SQL Viewer</h2>
    <div class="tabs" id="sql-tabs"></div>
    <div class="tab-panel active">
        <div class="toolbar">
            <input type="text" class="search-box" id="sql-search" placeholder="Cari nama file / title / isi…" autocomplete="off">
            <div class="folder-path" id="sql-info"></div>
            <button class="btn-secondary" id="sql-refresh">🔄 Muat Ulang</button>
            <button class="btn-bulk" id="sql-bulk" disabled>➜ File (0)</button>
            <button class="btn-add" id="sql-add">+ Tambah Data</button>
        </div>
        <div class="empty" id="sql-empty">Memuat…</div>
        <table id="sql-table" style="display:none;">
            <thead>
                <tr>
                    <th style="width:50px">No</th>
                    <th style="width:20%">Nama File</th>
                    <th style="width:25%">Title</th>
                    <th>Isi (50 karakter pertama)</th>
                    <th style="width:140px; text-align:center;"><input type="checkbox" class="check-all" title="Pilih semua"> Aksi</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<!-- DIALOG KONFIRMASI -->
<div class="modal-backdrop" id="modal-confirm">
    <div class="modal" style="max-width: 560px;">
        <div class="modal-header"><strong id="confirm-title"></strong></div>
        <div class="modal-body" id="confirm-body"></div>
        <div class="modal-footer" id="confirm-footer"></div>
    </div>
</div>
<div class="modal-backdrop" id="modal-progress"><div class="modal" id="progress-text"></div></div>
<div class="toast" id="toast"></div>

<!-- MODAL VIEW/EDIT -->
<div class="modal-backdrop" id="modal">
    <div class="modal">
        <div class="modal-header">
            <strong id="modal-title">Preview</strong>
            <div class="modal-actions">
                <button id="btn-copy" title="Copy isi file">📋</button>
                <button id="btn-edit" title="Edit file">✏️</button>
                <button class="modal-close" id="modal-close" title="Tutup">&times;</button>
            </div>
        </div>
        <div class="modal-body" id="modal-body">
            <div class="content-view">Memuat…</div>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH -->
<div class="modal-backdrop" id="modal-add">
    <div class="modal" style="max-width: 600px;">
        <div class="modal-header">
            <strong id="add-heading">Tambah File Baru</strong>
            <button class="modal-close" onclick="closeAddModal()" title="Tutup">&times;</button>
        </div>
        <div class="modal-body" style="display:block;">
            <div class="form-group">
                <label>Nama File</label>
                <input type="text" id="add-filename" placeholder="contoh: soal_baru.txt" autocomplete="off">
            </div>
            <div class="form-group" style="height: 250px;">
                <label>Isi File</label>
                <textarea id="add-content" style="flex:1; height:100%;" placeholder="{&#10;  &quot;title&quot;: &quot;Judul&quot;&#10;}"></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" onclick="closeAddModal()">Batal</button>
            <button class="btn-primary" id="btn-save-add" onclick="saveNewFile()">Simpan</button>
        </div>
    </div>
</div>

<!-- MODAL HAPUS -->
<div class="modal-backdrop" id="modal-delete">
    <div class="modal" style="max-width: 450px;">
        <div class="modal-header" style="border-bottom:none;">
            <strong>Konfirmasi Hapus</strong>
            <button class="modal-close" onclick="closeDeleteModal()" title="Tutup">&times;</button>
        </div>
        <div class="modal-body" style="display:block; padding-top: 0;">
            <p style="font-family: system-ui; margin-top:0;">Ketik nama file <strong id="del-filename-label" style="color:#d00;"></strong> untuk mengonfirmasi penghapusan:</p>
            <input type="text" id="del-confirm-input" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" autocomplete="off">
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" onclick="closeDeleteModal()">Batal</button>
            <button class="btn-danger" id="btn-confirm-del" disabled onclick="executeDelete()">Hapus Permanen</button>
        </div>
    </div>
</div>

<script>
const API_URL   = <?= json_encode($API_URL) ?>;
const API_KEY   = <?= json_encode($API_KEY) ?>;
const API_TABLE = <?= json_encode($API_TABLE) ?>;
const API_TABLE_SOAL1 = <?= json_encode($API_TABLE_SOAL1) ?>;
const API_TABLE_PENELITIAN = <?= json_encode($API_TABLE_PENELITIAN) ?>;
const SQL_TABLES = [API_TABLE, API_TABLE_SOAL1, API_TABLE_PENELITIAN];
const FOLDERS   = <?= json_encode(array_values($folders), JSON_HEX_TAG) ?>;

const $ = id => document.getElementById(id);

/* ==== Helper umum ==== */
function el(tag, props = {}, ...children) {
    const node = Object.assign(document.createElement(tag), props);
    node.append(...children);
    return node;
}
const esc  = s => String(s).replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
const norm = s => String(s ?? '').replace(/\r\n/g, '\n');
const withTxt = name => /\.txt$/i.test(name) ? name : name + '.txt';
const badName = name => /[\\\/:*?"<>|\x00-\x1F]/.test(name);
const rowsIn = (f, list = sqlRows) => list.filter(r => (r.x_02 ?? '') === (f ?? ''));
const sameName = (a, b) => String(a ?? '').toLowerCase() === String(b ?? '').toLowerCase();

function toast(msg) {
    const t = $('toast');
    t.textContent = msg;
    t.style.display = 'block';
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => t.style.display = 'none', 3000);
}

// Nama alternatif: soal.txt -> soal_2.txt
function suggestName(name, taken) {
    const used = new Set(taken.map(n => String(n).toLowerCase()));
    const base = name.replace(/\.txt$/i, '');
    let i = 2;
    while (used.has(`${base}_${i}.txt`.toLowerCase())) i++;
    return `${base}_${i}.txt`;
}

/* Dialog dengan beberapa tombol. Mengembalikan value tombol, atau null jika batal */
function dialog(title, bodyNodes, buttons, cancelLabel = 'Batal') {
    return new Promise(resolve => {
        const box = $('modal-confirm');
        const done = value => { box.classList.remove('show'); document.removeEventListener('keydown', onKey, true); resolve(value); };
        const onKey = e => { if (e.key === 'Escape') { e.stopPropagation(); done(null); } };
        $('confirm-title').textContent = title;
        $('confirm-body').replaceChildren(...bodyNodes);
        $('confirm-footer').replaceChildren(
            el('button', { className: 'btn-secondary', textContent: cancelLabel, onclick: () => done(null) }),
            ...buttons.map(b => el('button', { className: b.cls || 'btn-primary', textContent: b.label, onclick: () => done(b.value) }))
        );
        document.addEventListener('keydown', onKey, true);
        box.classList.add('show');
    });
}

/* ==== Akses file (PHP) ==== */
async function phpPost(data) {
    const res = await fetch(window.location.pathname, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(data).toString()
    });
    return res.json();
}

async function readFile(folder, file) {
    const res = await fetch('?action=file&folder=' + encodeURIComponent(folder) + '&file=' + encodeURIComponent(file), { cache: 'no-store' });
    const text = await res.text();
    if (!res.ok) throw new Error(text);
    return text;
}

/* ==== Akses SQL (API) ==== */
async function api(method, params = {}, body = null, table = API_TABLE) {
    const url = new URL(API_URL);
    url.search = new URLSearchParams({ table, ...params }).toString();
    const headers = { 'X-Custom-Auth': API_KEY };
    if (body) headers['Content-Type'] = 'application/json';
    const res = await fetch(url, { method, headers, body: body ? JSON.stringify(body) : undefined, cache: 'no-store' });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.success === false) throw new Error(data.error || data.message || 'HTTP ' + res.status);
    return data;
}

let sqlRows = [];
let sqlFolder = FOLDERS[0] || '';
let sqlTable = API_TABLE;                 // tabel yang sedang dibuka di SQL Viewer
const canTransfer = () => sqlTable === API_TABLE;   // tombol transfer hanya untuk tabel utama
const sqlSelected = new Set();
let sqlShown = [];

// Ambil semua baris (API membatasi 500 per request)
async function fetchRows(table) {
    const all = [];
    try {
        let total = 0;
        do {
            const data = await api('GET', { limit: 500, offset: all.length }, null, table);
            total = data.total;
            all.push(...data.data);
            if (!data.data.length) break;
        } while (all.length < total);
    } catch (err) {
        // Tabel belum dibuat: akan dibuat otomatis saat POST pertama
        if (!/no such table/i.test(err.message)) throw err;
    }
    return all;
}

// Muat ulang data untuk tabel yang sedang dibuka di SQL Viewer
async function fetchSqlRows() {
    const table = sqlTable;
    const all = await fetchRows(table);
    if (table !== sqlTable) return sqlRows;   // pindah tab saat memuat: abaikan hasil lama
    sqlRows = all;
    const ids = new Set(all.map(r => r.id_x));
    sqlSelected.forEach(id => { if (!ids.has(id)) sqlSelected.delete(id); });
    return all;
}

/* ==== Tampilan SQL Viewer ==== */
function extractTitle(content) {
    try {
        const d = JSON.parse(String(content).trim());
        if (typeof d?.meta?.title === 'string') return d.meta.title;
        if (typeof d?.title === 'string') return d.title;
    } catch (e) {}
    return '';
}
const preview = content => Array.from(String(content ?? '')).slice(0, 50).join('').replace(/\s+/g, ' ').trim();

function sqlFolderList() {
    const extra = sqlRows.map(r => r.x_02 ?? '').filter(f => !FOLDERS.includes(f));
    return [...FOLDERS, ...[...new Set(extra)].sort()];
}

// Sesuaikan tampilan dengan tabel aktif (soal1 = tanpa transfer)
function applySqlUi() {
    const t = canTransfer();
    $('sql-heading').textContent = '🗄️ SQL Viewer' + (t ? '' : ' ' + sqlTable);
    $('sql-bulk').style.display = t ? '' : 'none';
    $('sql-table').querySelector('.check-all').style.display = t ? '' : 'none';
}

function renderSql() {
    applySqlUi();
    const folders = sqlFolderList();
    if (!folders.includes(sqlFolder)) sqlFolder = folders[0] || '';

    $('sql-tabs').replaceChildren(...folders.map(f => el('button', {
        className: 'tab-btn' + (f === sqlFolder ? ' active' : ''),
        textContent: (f || '(tanpa folder)') + (rowsIn(f).length ? ` (${rowsIn(f).length})` : ''),
        onclick: () => { sqlFolder = f; renderSql(); }
    })));

    const inFolder = sqlRows
        .filter(r => (r.x_02 ?? '') === sqlFolder)
        .sort((a, b) => String(a.x_01 ?? '').localeCompare(String(b.x_01 ?? ''), undefined, { numeric: true, sensitivity: 'base' }));

    const q = $('sql-search').value.trim().toLowerCase();
    const shown = inFolder.filter(r => !q ||
        `${r.x_01 ?? ''} ${extractTitle(r.x_03)} ${preview(r.x_03)}`.toLowerCase().includes(q));

    $('sql-table').querySelector('tbody').replaceChildren(...shown.map((r, i) => el('tr', {},
        el('td', { textContent: i + 1 }),
        el('td', { textContent: r.x_01 ?? '' }),
        el('td', { textContent: extractTitle(r.x_03) }),
        el('td', { className: 'content', textContent: preview(r.x_03) || '(kosong)', onclick: () => openSqlRow(r) }),
        el('td', { className: 'actions' },
            ...(canTransfer() ? [
                el('input', { type: 'checkbox', className: 'check-row', title: 'Pilih untuk transfer massal', checked: sqlSelected.has(r.id_x),
                    onchange: e => { e.target.checked ? sqlSelected.add(r.id_x) : sqlSelected.delete(r.id_x); updateSqlBulk(); } }),
                el('button', { className: 'btn-transfer', textContent: '➜ File', title: 'Buat file dari data SQL', onclick: e => sqlToFile(r, e.target) }),
                ' '
            ] : []),
            el('button', { className: 'btn-delete', textContent: '🗑️', title: 'Hapus data SQL', onclick: () => deleteSqlRow(r) })
        )
    )));

    sqlShown = shown;
    updateSqlBulk();
    $('sql-info').textContent = `Tabel ${sqlTable} · ${inFolder.length} data di folder ini · ${sqlRows.length} total`;
    $('sql-table').style.display = shown.length ? 'table' : 'none';
    $('sql-empty').style.display = shown.length ? 'none' : 'block';
    $('sql-empty').textContent = inFolder.length ? 'Tidak ada baris yang cocok dengan pencarian.' : 'Belum ada data SQL untuk folder ini.';
}

async function loadSql() {
    const table = sqlTable;
    $('sql-table').style.display = 'none';
    $('sql-empty').style.display = 'block';
    $('sql-empty').textContent = 'Memuat…';
    try {
        await fetchSqlRows();
        if (table !== sqlTable) return;
        renderSql();
    } catch (err) {
        if (table === sqlTable) $('sql-empty').textContent = 'Gagal memuat data SQL: ' + err.message;
    }
}

$('sql-search').addEventListener('input', renderSql);
$('sql-refresh').addEventListener('click', loadSql);
$('sql-add').addEventListener('click', () => openAddModal(sqlFolder, 'sql'));

/* ==== Tab utama ==== */
function showView(id, table = API_TABLE) {
    const isSql = id === 'view-sql';
    if (isSql && !SQL_TABLES.includes(table)) table = API_TABLE;
    document.querySelectorAll('.main-tab').forEach(b => b.classList.toggle('active',
        b.dataset.view === id && (!isSql || (b.dataset.table || API_TABLE) === table)));
    document.querySelectorAll('.view').forEach(v => v.classList.toggle('active', v.id === id));
    try {
        localStorage.setItem('viewer-main-tab', id);
        if (isSql) localStorage.setItem('viewer-sql-table', table);
    } catch (e) {}
    if (isSql) {
        if (table !== sqlTable) {   // ganti tabel: reset pilihan, pencarian, dan folder
            sqlTable = table;
            sqlRows = [];
            sqlSelected.clear();
            sqlFolder = FOLDERS[0] || '';
            $('sql-search').value = '';
        }
        loadSql();
    }
}
document.querySelectorAll('.main-tab').forEach(b => b.addEventListener('click', () => showView(b.dataset.view, b.dataset.table || API_TABLE)));

/* ==== Tab folder (File Viewer) ==== */
document.querySelectorAll('#tabs .tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('#tabs .tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('#view-file .tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        $(btn.dataset.target).classList.add('active');
    });
});

/* ==== Baris tabel File Viewer ==== */
const filePanel = folder => [...document.querySelectorAll('#view-file .tab-panel')].find(p => p.dataset.folder === folder);
const fileRow = (folder, name) => [...(filePanel(folder)?.querySelectorAll('tbody tr') || [])].find(tr => tr.dataset.filename === name);

function renumberRows(panel) {
    const rows = panel.querySelectorAll('tbody tr');
    rows.forEach((row, i) => row.querySelector('.col-no').textContent = i + 1);
    // Label tab: "folder (jumlah)"; kurung disembunyikan kalau kosong
    const btn = document.querySelector(`#tabs .tab-btn[data-target="${panel.id}"]`);
    if (btn) btn.textContent = btn.dataset.label + (rows.length ? ` (${rows.length})` : '');
}

// Tambah baris baru atau perbarui baris yang sudah ada
function upsertFileRow(folder, name, data) {
    const panel = filePanel(folder);
    if (!panel) return;
    let tr = fileRow(folder, name);
    if (!tr) {
        const content = el('td', { className: 'content col-content' });
        content.dataset.folder = folder;
        content.dataset.file = name;
        tr = el('tr', {},
            el('td', { className: 'col-no' }),
            el('td', { textContent: name }),
            el('td', { className: 'col-title' }),
            content,
            el('td', { className: 'actions' },
                el('input', { type: 'checkbox', className: 'check-row', title: 'Pilih untuk transfer massal' }),
                el('button', { className: 'btn-transfer', textContent: '➜ SQL', title: 'Transfer file ke SQL', onclick: e => fileToSql(e.target) }),
                ' ',
                el('button', { className: 'btn-delete', textContent: '🗑️', title: 'Hapus file', onclick: e => openDeleteModal(e.target) })
            )
        );
        tr.dataset.filename = name;
        panel.querySelector('tbody').appendChild(tr);
        renumberRows(panel);
    }
    tr.dataset.search = data.search;
    tr.querySelector('.col-title').textContent = data.title;
    tr.querySelector('.col-content').textContent = data.preview;
    panel.querySelector('.empty').style.display = 'none';
    panel.querySelector('table').style.display = 'table';
}

/* ==== Modal View/Edit (dipakai File & SQL) ==== */
const modal      = $('modal');
const modalBody  = $('modal-body');
const modalTitle = $('modal-title');
const btnEdit    = $('btn-edit');

let current = null;      // { source: 'file'|'sql', folder, file, id }
let currentContent = '';
let isEditing = false;

function setViewMode(text) {
    isEditing = false;
    btnEdit.textContent = '✏️';
    btnEdit.title = 'Edit';
    modalBody.replaceChildren(el('div', { className: 'content-view', textContent: text }));
}

async function openViewer(target, title, loader) {
    current = target;
    currentContent = '';
    modalTitle.textContent = title;
    setViewMode('Memuat…');
    btnEdit.disabled = true;
    modal.classList.add('show');
    try {
        const text = await loader();
        if (current !== target) return;
        currentContent = text;
        setViewMode(text);
        btnEdit.disabled = false;
    } catch (err) {
        if (current === target) setViewMode('Gagal: ' + err.message);
    }
}

function openSqlRow(r) {
    const table = sqlTable;
    openViewer({ source: 'sql', folder: r.x_02, file: r.x_01, id: r.id_x, table },
        `SQL ${table} #${r.id_x} · ${r.x_02 ?? ''} / ${r.x_01 ?? ''}`,
        async () => (await api('GET', { id_x: r.id_x }, null, table)).data.x_03 ?? '');
}

document.querySelector('#view-file').addEventListener('click', e => {
    const td = e.target.closest('td.content');
    if (!td) return;
    const { folder, file } = td.dataset;
    openViewer({ source: 'file', folder, file }, folder + ' / ' + file, () => readFile(folder, file));
});

$('modal-close').addEventListener('click', () => {
    if (isEditing && $('edit-textarea').value !== norm(currentContent) && !confirm('Ada perubahan yang belum disimpan. Yakin ingin menutup?')) return;
    isEditing = false;
    modal.classList.remove('show');
});
modal.addEventListener('click', e => { if (e.target === modal) $('modal-close').click(); });
document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if (modal.classList.contains('show')) $('modal-close').click();
    if ($('modal-delete').classList.contains('show')) closeDeleteModal();
});

$('btn-copy').addEventListener('click', async () => {
    const text = isEditing ? $('edit-textarea').value : currentContent;
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
        const btn = $('btn-copy');
        btn.textContent = '✅';
        setTimeout(() => btn.textContent = '📋', 1500);
    } catch (err) { alert('Gagal copy ke clipboard: ' + err); }
});

btnEdit.addEventListener('click', () => { if (isEditing) saveEdit(); else enterEditMode(); });

function enterEditMode() {
    isEditing = true;
    btnEdit.textContent = '💾';
    btnEdit.title = 'Simpan';
    modalBody.replaceChildren(el('textarea', { id: 'edit-textarea', value: currentContent }));
}

async function saveEdit() {
    const content = $('edit-textarea').value;
    const target = current;
    btnEdit.disabled = true;
    btnEdit.textContent = '⏳';
    try {
        if (target.source === 'file') {
            const data = await phpPost({ action: 'save', folder: target.folder, file: target.file, content });
            if (data.status !== 'success') throw new Error(data.message);
            upsertFileRow(target.folder, target.file, data);
        } else {
            await api('PUT', { id_x: target.id }, { x_03: content }, target.table);
            if (target.table === sqlTable) await loadSql();
        }
        currentContent = content;
        setViewMode(content);
    } catch (err) {
        alert('Gagal: ' + err.message);
        btnEdit.textContent = '💾';
    } finally {
        btnEdit.disabled = false;
    }
}

/* ==== Search (File Viewer) ==== */
document.querySelectorAll('#view-file .search-box').forEach(box => {
    box.addEventListener('input', () => {
        const q = box.value.trim().toLowerCase();
        const panel = box.closest('.tab-panel');
        const rows = panel.querySelectorAll('tbody tr');
        let visible = 0;
        rows.forEach(tr => {
            const ok = q === '' || (tr.dataset.search || '').indexOf(q) !== -1;
            tr.style.display = ok ? '' : 'none';
            if (ok) visible++;
        });
        panel.querySelector('.no-result').style.display = (visible === 0 && rows.length > 0) ? 'block' : 'none';
        panel.querySelector('.empty').style.display = (rows.length === 0) ? 'block' : 'none';
        updateFileBulk(panel);
    });
});

/* ==== TRANSFER: File / input -> SQL ==== */
// Cek x_01 dulu; kalau sudah ada, minta konfirmasi. Return true jika tersimpan.
async function saveToSql(folder, name, content, table = API_TABLE) {
    const rows = await fetchRows(table);   // selalu cek data terbaru
    // Duplikat = nama file SAMA dan folder SAMA. Nama sama di folder lain bukan duplikat.
    const matches = rowsIn(folder, rows).filter(r => sameName(r.x_01, name));
    let finalName = name;
    let updateId = null;

    if (matches.length) {
        const select = el('select', {}, ...matches.map(r => el('option', {
            value: r.id_x,
            textContent: `#${r.id_x} · ${r.x_02 ?? '(tanpa folder)'} / ${r.x_01}` +
                (norm(r.x_03) === norm(content) ? ' — isi SAMA' : ' — isi BERBEDA')
        })));
        const input = el('input', { type: 'text', value: suggestName(name, rowsIn(folder, rows).map(r => r.x_01)) });

        const choice = await dialog('Nama sudah ada di folder ini', [
            el('div', { innerHTML: `<b>${esc(folder)} / ${esc(name)}</b> sudah ada di tabel <b>${esc(table)}</b>.` }),
            el('label', { textContent: 'Data lama yang akan di-update' }), select,
            el('label', { textContent: 'Atau simpan sebagai nama baru' }), input
        ], [
            { label: 'Update data lama', value: 'update', cls: 'btn-danger' },
            { label: 'Simpan nama baru', value: 'rename' }
        ]);
        if (choice === null) return false;

        if (choice === 'update') {
            const old = matches.find(r => r.id_x === Number(select.value));
            updateId = old.id_x;
            finalName = old.x_01;
        } else if (choice === 'rename') {
            finalName = withTxt(input.value.trim());
            if (!input.value.trim() || badName(finalName)) { alert('Nama file tidak valid.'); return false; }
            if (rowsIn(folder, rows).some(r => sameName(r.x_01, finalName))) { alert(`"${finalName}" juga sudah ada di folder ini. Pakai nama lain.`); return false; }
        }
    }

    const body = { x_01: finalName, x_02: folder, x_03: content };
    if (updateId) await api('PUT', { id_x: updateId }, body, table);
    else await api('POST', {}, body, table);

    toast(`${updateId ? 'Data di-update' : 'Tersimpan ke SQL'}: ${folder} / ${finalName}`);
    return true;
}

async function fileToSql(btn) {
    const { folder, file } = btn.closest('tr').querySelector('.col-content').dataset;
    btn.disabled = true;
    try {
        await saveToSql(folder, file, await readFile(folder, file));
    } catch (err) {
        alert('Gagal transfer ke SQL: ' + err.message);
    } finally {
        btn.disabled = false;
    }
}

/* ==== TRANSFER: SQL -> File ==== */
async function sqlToFile(row, btn) {
    btn.disabled = true;
    try {
        // Ambil isi terbaru langsung dari database
        const fresh = (await api('GET', { id_x: row.id_x }, null, sqlTable)).data;
        const content = fresh.x_03 ?? '';
        let name = (fresh.x_01 ?? '').trim();
        let folder = fresh.x_02 ?? '';

        if (!name || badName(name)) { alert('Kolom x_01 (nama file) kosong atau mengandung karakter terlarang.'); return; }
        name = withTxt(name);

        if (!FOLDERS.includes(folder)) {
            const select = el('select', {}, ...FOLDERS.map(f => el('option', { value: f, textContent: f })));
            const ok = await dialog('Folder tidak dikenal', [
                el('div', { textContent: `Folder "${folder}" (kolom x_02) tidak ada di daftar. Pilih folder tujuan:` }), select
            ], [{ label: 'Lanjut', value: 'ok' }]);
            if (!ok) return;
            folder = select.value;
        }

        let overwrite = false;
        for (;;) {
            const data = await phpPost({ action: 'from_sql', folder, filename: name, content, overwrite: overwrite ? '1' : '0' });

            if (data.status === 'success') {
                upsertFileRow(folder, data.filename, data);
                toast(`${overwrite ? 'File ditimpa' : 'File dibuat'}: ${folder} / ${data.filename}`);
                return;
            }
            if (data.status !== 'exists') throw new Error(data.message);

            const taken = [...(filePanel(folder)?.querySelectorAll('tbody tr') || [])].map(tr => tr.dataset.filename);
            const input = el('input', { type: 'text', value: suggestName(data.filename, [...taken, data.filename]) });
            const choice = await dialog('File sudah ada', [
                el('div', { innerHTML: `<b>${esc(data.filename)}</b> sudah ada di folder <b>${esc(folder)}</b>. Isinya <b>${data.same ? 'SAMA' : 'BERBEDA'}</b> dengan data SQL.` }),
                el('label', { textContent: 'Nama file baru' }), input
            ], [
                { label: 'Timpa file lama', value: 'overwrite', cls: 'btn-danger' },
                { label: 'Buat file baru', value: 'rename' }
            ]);
            if (choice === null) return;

            if (choice === 'overwrite') {
                overwrite = true;
            } else {
                if (!input.value.trim() || badName(input.value.trim())) { alert('Nama file tidak valid.'); return; }
                name = withTxt(input.value.trim());   // dicek ulang oleh server
            }
        }
    } catch (err) {
        alert('Gagal membuat file: ' + err.message);
    } finally {
        btn.disabled = false;
    }
}

/* ==== PILIHAN CHECKBOX ==== */
function setBulkState(button, label, count, checkAll, visibleChecks) {
    button.textContent = `${label} (${count})`;
    button.disabled = count === 0;
    const on = visibleChecks.filter(Boolean).length;
    checkAll.checked = on > 0 && on === visibleChecks.length;
    checkAll.indeterminate = on > 0 && on < visibleChecks.length;
}

function updateFileBulk(panel) {
    const visible = [...panel.querySelectorAll('tbody tr')].filter(tr => tr.style.display !== 'none');
    setBulkState(panel.querySelector('.btn-bulk'), '➜ SQL', panel.querySelectorAll('tbody .check-row:checked').length,
        panel.querySelector('.check-all'), visible.map(tr => tr.querySelector('.check-row').checked));
}

const sqlPicked = () => sqlRows.filter(r => (r.x_02 ?? '') === sqlFolder && sqlSelected.has(r.id_x));

function updateSqlBulk() {
    setBulkState($('sql-bulk'), '➜ File', sqlPicked().length,
        $('sql-table').querySelector('.check-all'), sqlShown.map(r => sqlSelected.has(r.id_x)));
}

// "Pilih semua" hanya mengenai baris yang sedang terlihat (sesuai pencarian)
$('view-file').addEventListener('change', e => {
    const panel = e.target.closest('.tab-panel');
    if (!panel) return;
    if (e.target.matches('.check-all')) {
        panel.querySelectorAll('tbody tr').forEach(tr => {
            if (tr.style.display !== 'none') tr.querySelector('.check-row').checked = e.target.checked;
        });
    }
    if (e.target.matches('.check-all, .check-row')) updateFileBulk(panel);
});

$('sql-table').querySelector('.check-all').addEventListener('change', e => {
    sqlShown.forEach(r => e.target.checked ? sqlSelected.add(r.id_x) : sqlSelected.delete(r.id_x));
    renderSql();
});

/* ==== TRANSFER MASSAL ==== */
const STOP = Symbol('stop');

// Konfirmasi duplikat; pilihan bisa diterapkan ke semua duplikat sejenis
async function askConflict(memo, kind, message, buttons) {
    if (memo[kind]) return memo[kind];
    const all = el('input', { type: 'checkbox' });
    const choice = await dialog('Duplikat ditemukan', [
        el('div', { innerHTML: message }),
        el('label', {}, all, ' Terapkan pilihan ini ke semua duplikat sejenis')
    ], [...buttons, { label: 'Lewati', value: 'skip', cls: 'btn-secondary' }], 'Hentikan');
    if (choice === null) throw STOP;
    if (all.checked) memo[kind] = choice;
    return choice;
}

// worker mengembalikan 'ok' atau 'skip'; error per item dicatat lalu lanjut
async function runBulk(title, items, labelOf, worker) {
    const result = { ok: [], skip: 0, fail: [], stopped: false };
    for (let i = 0; i < items.length; i++) {
        $('progress-text').textContent = `${title}: ${i + 1} / ${items.length} — ${labelOf(items[i])}`;
        $('modal-progress').classList.add('show');
        try {
            if (await worker(items[i]) === 'skip') result.skip++;
            else result.ok.push(items[i]);
        } catch (err) {
            if (err === STOP) { result.stopped = true; break; }
            result.fail.push(`${labelOf(items[i])}: ${err.message}`);
        }
    }
    $('modal-progress').classList.remove('show');
    return result;
}

function showSummary(result, total) {
    const rest = total - result.ok.length - result.skip - result.fail.length;
    return dialog(result.stopped ? 'Transfer dihentikan' : 'Transfer selesai', [
        el('div', { textContent: `Berhasil: ${result.ok.length} · Dilewati: ${result.skip} · Gagal: ${result.fail.length}` +
            (rest ? ` · Belum diproses: ${rest}` : '') }),
        ...result.fail.map(msg => el('div', { textContent: '• ' + msg }))
    ], [], 'Tutup');
}

async function bulkFileToSql(button) {
    const panel = button.closest('.tab-panel');
    const folder = panel.dataset.folder;
    const checks = [...panel.querySelectorAll('tbody .check-row:checked')];
    const names = checks.map(c => c.closest('tr').dataset.filename);
    button.disabled = true;
    try {
        const rows = await fetchRows(API_TABLE);
        const memo = {};
        const result = await runBulk('Transfer ke SQL', names, n => n, async name => {
            const content = await readFile(folder, name);
            // Duplikat = nama SAMA dan folder SAMA; nama sama di folder lain langsung ditambahkan
            const old = rowsIn(folder, rows).find(r => sameName(r.x_01, name));   // urutan API: data terbaru dulu
            let finalName = name;
            let updateRow = null;

            if (old) {
                const state = norm(old.x_03) === norm(content) ? 'SAMA' : 'BERBEDA';
                const choice = await askConflict(memo, 'same', `<b>${esc(folder)} / ${esc(name)}</b> sudah ada di SQL (#${old.id_x}), isinya <b>${state}</b>.`,
                    [{ label: 'Update data lama', value: 'update', cls: 'btn-danger' }, { label: 'Simpan nama baru', value: 'rename' }]);
                if (choice === 'skip') return 'skip';
                if (choice === 'update') { updateRow = old; finalName = old.x_01; }
                if (choice === 'rename') finalName = suggestName(name, rowsIn(folder, rows).map(r => r.x_01));
            }

            const body = { x_01: finalName, x_02: folder, x_03: content };
            if (updateRow) {
                await api('PUT', { id_x: updateRow.id_x }, body);
                Object.assign(updateRow, body);
            } else {
                const res = await api('POST', {}, body);
                rows.unshift({ id_x: res.id_x, ...body });
            }
            return 'ok';
        });
        // Yang berhasil dilepas centangnya; sisanya tetap tercentang untuk diulang
        checks.forEach(c => { if (result.ok.includes(c.closest('tr').dataset.filename)) c.checked = false; });
        await showSummary(result, names.length);
    } catch (err) {
        alert('Gagal transfer ke SQL: ' + err.message);
    } finally {
        updateFileBulk(panel);
    }
}

async function bulkSqlToFile() {
    const rows = sqlPicked();
    const sourceFolder = sqlFolder;
    let folder = sourceFolder;
    $('sql-bulk').disabled = true;
    try {
        if (!FOLDERS.includes(folder)) {
            const select = el('select', {}, ...FOLDERS.map(f => el('option', { value: f, textContent: f })));
            const ok = await dialog('Folder tidak dikenal', [
                el('div', { textContent: `Folder "${folder}" tidak ada di daftar. Pilih folder tujuan:` }), select
            ], [{ label: 'Lanjut', value: 'ok' }]);
            if (!ok) return;
            folder = select.value;
        }

        const memo = {};
        const result = await runBulk('Membuat file', rows, r => r.x_01 || '#' + r.id_x, async row => {
            const fresh = (await api('GET', { id_x: row.id_x }, null, sqlTable)).data;
            const content = fresh.x_03 ?? '';
            let name = (fresh.x_01 ?? '').trim();
            if (!name || badName(name)) throw new Error('x_01 kosong atau mengandung karakter terlarang.');
            name = withTxt(name);

            const send = overwrite => phpPost({ action: 'from_sql', folder, filename: name, content, overwrite: overwrite ? '1' : '0' });
            let data = await send(false);
            if (data.status === 'exists') {
                const choice = await askConflict(memo, 'file',
                    `<b>${esc(folder)} / ${esc(data.filename)}</b> sudah ada sebagai file, isinya <b>${data.same ? 'SAMA' : 'BERBEDA'}</b>.`,
                    [{ label: 'Timpa file lama', value: 'overwrite', cls: 'btn-danger' }, { label: 'Buat file baru', value: 'rename' }]);
                if (choice === 'skip') return 'skip';
                if (choice === 'overwrite') data = await send(true);
                else {
                    const taken = [data.filename];
                    const original = data.filename;
                    do {
                        name = suggestName(original, taken);
                        taken.push(name);
                        data = await send(false);
                    } while (data.status === 'exists');
                }
            }
            if (data.status !== 'success') throw new Error(data.message);
            upsertFileRow(folder, data.filename, data);
            return 'ok';
        });
        result.ok.forEach(r => sqlSelected.delete(r.id_x));
        await showSummary(result, rows.length);
    } catch (err) {
        alert('Gagal membuat file: ' + err.message);
    } finally {
        renderSql();
    }
}
$('sql-bulk').addEventListener('click', bulkSqlToFile);

/* ==== MODAL TAMBAH (File & SQL) ==== */
let addTarget = { folder: '', source: 'file' };

function openAddModal(folder, source = 'file') {
    addTarget = { folder, source };
    $('add-heading').textContent = (source === 'sql' ? `Tambah Data SQL (${sqlTable})` : 'Tambah File Baru') + ' — ' + folder;
    $('add-filename').value = '';
    $('add-content').value = '';
    $('modal-add').classList.add('show');
}
function closeAddModal() { $('modal-add').classList.remove('show'); }

async function saveNewFile() {
    let filename = $('add-filename').value.trim();
    const content = $('add-content').value;
    const { folder, source } = addTarget;
    if (!filename) { alert('Nama file wajib diisi.'); return; }

    const btn = $('btn-save-add');
    btn.disabled = true;
    btn.textContent = 'Menyimpan...';
    try {
        if (source === 'sql') {
            filename = withTxt(filename);
            if (badName(filename)) throw new Error('Nama file tidak valid.');
            if (await saveToSql(folder, filename, content, sqlTable)) { closeAddModal(); await loadSql(); }
        } else {
            const data = await phpPost({ action: 'add', folder, filename, content });
            if (data.status !== 'success') throw new Error(data.message);
            closeAddModal();
            upsertFileRow(folder, data.filename, data);
        }
    } catch (err) {
        alert('Gagal: ' + err.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Simpan';
    }
}

/* ==== MODAL HAPUS (File & SQL) ==== */
let deleteAction = null;

function openConfirmDelete(name, action) {
    deleteAction = action;
    $('del-filename-label').textContent = name;
    const input = $('del-confirm-input');
    const confirmBtn = $('btn-confirm-del');
    input.value = '';
    confirmBtn.disabled = true;
    confirmBtn.textContent = 'Hapus Permanen';
    input.oninput = () => confirmBtn.disabled = (input.value !== name);
    $('modal-delete').classList.add('show');
    setTimeout(() => input.focus(), 100);
}
function closeDeleteModal() { $('modal-delete').classList.remove('show'); }

function openDeleteModal(btn) {
    const tr = btn.closest('tr');
    const file = tr.dataset.filename;
    const folder = tr.querySelector('.col-content').dataset.folder;
    openConfirmDelete(file, async () => {
        const data = await phpPost({ action: 'delete', folder, file });
        if (data.status !== 'success') throw new Error(data.message);
        const panel = tr.closest('.tab-panel');
        tr.remove();
        renumberRows(panel);
        updateFileBulk(panel);
        if (!panel.querySelector('tbody tr')) {
            panel.querySelector('table').style.display = 'none';
            const empty = panel.querySelector('.empty');
            empty.textContent = 'Tidak ada file .txt di folder ' + folder;
            empty.style.display = 'block';
        }
    });
}

function deleteSqlRow(r) {
    // Baris tanpa nama: konfirmasi dengan mengetik id_x
    openConfirmDelete(r.x_01 || String(r.id_x), async () => {
        await api('DELETE', { id_x: r.id_x }, null, sqlTable);
        await loadSql();
    });
}

async function executeDelete() {
    const btn = $('btn-confirm-del');
    btn.disabled = true;
    btn.textContent = 'Menghapus...';
    try {
        await deleteAction();
        closeDeleteModal();
    } catch (err) {
        alert('Gagal: ' + err.message);
        btn.disabled = false;
        btn.textContent = 'Hapus Permanen';
    }
}

/* ==== Buka tab terakhir ==== */
try { if (localStorage.getItem('viewer-main-tab') === 'view-sql') showView('view-sql', localStorage.getItem('viewer-sql-table') || API_TABLE); } catch (e) {}
</script>
</body>
</html>