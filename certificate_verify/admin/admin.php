<?php 
require_once __DIR__ . '/_header.php';
$m = db();

$msg = "";

// ✅ अगर Delete PDF request आया
if (isset($_POST['delete_pdf']) && !empty($_POST['id'])) {
    $id = (int)$_POST['id'];

    // certificate record निकालो
    $stmt = $m->prepare("SELECT pdf_path FROM certificates WHERE id=?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $resPdf = $stmt->get_result();
    $row = $resPdf->fetch_assoc();

     if ($row && !empty($row['pdf_path'])) {
        // ✅ Server path (not URL!)
        $filePath = dirname(__DIR__)."/".$row["pdf_path"];



        if (file_exists($filePath)) {
            unlink($filePath); // server से delete
        }

        // DB update
        $upd = $m->prepare("UPDATE certificates SET pdf_path='' WHERE id=?");
        $upd->bind_param('i', $id);
        $upd->execute();

        $msg = "PDF deleted successfully!";
    } else {
        $msg = "No PDF found for this record!";
    }
}

// ✅ Search / Listing
$search = trim($_GET['q'] ?? '');
if ($search !== '') {
  $like = '%' . $search . '%';
  $stmt = $m->prepare("SELECT * FROM certificates WHERE reg_no LIKE ? OR name LIKE ? OR course_name LIKE ? ORDER BY created_at DESC");
  $stmt->bind_param('sss', $like, $like, $like);
  $stmt->execute(); 
  $res = $stmt->get_result();
} else {
  $res = $m->query("SELECT * FROM certificates ORDER BY created_at DESC");
}

$rows = [];
if ($res) { 
    while($r = $res->fetch_assoc()) $rows[] = $r; 
}
?>
<h3 class="mb-3">Certificates</h3>

<?php if (!empty($msg)): ?>
  <div class="alert alert-info"><?= e($msg) ?></div>
<?php endif; ?>

<form class="row g-2 mb-3" method="get">
  <div class="col-md-6">
    <input type="text" class="form-control" name="q" placeholder="Search by Reg No, Name, Course" value="<?= e($search) ?>">
  </div>
  <div class="col-md-2">
    <button class="btn btn-outline-secondary w-100">Search</button>
  </div>
  <div class="col-md-4 text-md-end">
    <a href="add_certificate.php" class="btn btn-primary">+ Add Certificate</a>
  </div>
</form>

<div class="table-responsive">
<table class="table table-striped align-middle">
  <thead class="table-light">
    <tr>
      <th>#</th>
      <th>Reg No</th>
      <th>Name</th>
      <th>Course</th>
      <th>Issue Date</th>
      <th>Download</th>
      <th>Actions</th>
    </tr>
  </thead>
  <tbody>
  <?php if (empty($rows)): ?>
    <tr>
      <td colspan="7" class="text-muted text-center">No certificates yet.</td>
    </tr>
  <?php else: foreach($rows as $i=>$r): ?>
    <tr>
      <td><?= $i+1 ?></td>
      <td><?= e($r['reg_no']) ?></td>
      <td><?= e($r['name']) ?></td>
      <td><?= e($r['course_name']) ?></td>
      <td><?= e($r['issue_date']) ?></td>
      <td><?= ((int)$r['download_allowed']) ? 'Allowed' : 'Blocked' ?></td>
      <td class="d-flex gap-2">
        <a class="btn btn-sm btn-outline-secondary" href="edit_certificate.php?id=<?= $r['id'] ?>">Edit</a>
        <form method="post" action="delete_certificate.php" class="d-inline" onsubmit="return confirm('Delete this record?')">
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['cert_csrf'] ?? '') ?>">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
        </form>
        <a class="btn btn-sm btn-outline-primary" href="../verify.php?reg_no=<?= urlencode($r['reg_no']) ?>" target="_blank">View</a>

        <?php if (!empty($r['pdf_path'])): ?>
          <form method="post" action="admin.php" class="d-inline">
            <input type="hidden" name="id" value="<?= $r['id'] ?>">
            <button type="submit" name="delete_pdf" class="btn btn-sm btn-outline-warning" onclick="return confirm('Delete only PDF file?')">Delete PDF</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; endif; ?>
  </tbody>
</table>
</div>

<?php include __DIR__ . '/_footer.php'; ?>
