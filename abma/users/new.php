<?php
defined('OJUBA_BOOT') || require_once dirname(__DIR__) . '/autoload.php'; // بوتستراب صريح (لا يعتمد على .htaccess/.user.ini)
 requireOwner(); ?>
<title>اضافة حساب جديد</title>
<?php
$role = 'editor';
$status = 'active';
if (isset($_POST['submit'])) {
  $csrf->verify();
  $username = safer($_POST['username'] ?? null);
  $email = safer($_POST['email'] ?? null);
  $password = $_POST['password'] ?? '';
  $confirm = $_POST['confirm_password'] ?? '';
  $role = in_array($_POST['role'] ?? '', ['owner', 'editor'], true) ? $_POST['role'] : 'editor';
  $status = in_array($_POST['status'] ?? '', ['active', 'disabled'], true) ? $_POST['status'] : 'active';

  if (empty($username) or empty($email) or empty($password)) {
    sweet("error", "خطأ", "جميع الحقول إجبارية");
  } elseif ($password !== $confirm) {
    sweet("error", "خطأ", "كلمة المرور غير متطابقة");
  } elseif (!isPasswordStrong($password)) {
    sweet("error", "خطأ", "كلمة المرور ضعيفة: يجب ألا تقل عن 8 أحرف وتحتوي على حرف ورقم معاً");
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sweet("error", "خطأ", "البريد الالكتروني غير صالح");
  } else {
    dbSelect("admins", "id", "WHERE username = ? OR email = ? LIMIT 1", [$username, $email]);
    if ($countrows >= 1) {
      sweet("error", "خطأ", "اسم المستخدم أو البريد الالكتروني مستخدم مسبقاً");
    } else {
      $hashed = password_hash(hash('sha512', $password), PASSWORD_BCRYPT);
      $columns = "username, email, password, role, status, date";
      $values = [$username, $email, $hashed, $role, $status, date('Y-m-d H:i:s')];
      $__uid = dbInsert("admins", $columns, $values);
      if (function_exists('adminPermsEnsure') && adminPermsEnsure()) {
        $__perms = $role === 'editor' ? adminPermsSanitize($_POST['perm_sections'] ?? [], !empty($_POST['perm_review']), !empty($_POST['perm_all'])) : null;
        dbUpdate("admins", "perms = ?", [$__perms ? json_encode($__perms) : null, $__uid], "WHERE id = ? LIMIT 1");
      }
      logAction("user_create", "تم إنشاء حساب أدمن جديد: " . $username . " (" . $role . ")");
      sweet("success", "تم", "تمت إضافة الحساب بنجاح", "users");
      exit;
    }
  }
}
?>
<div class="card mb-4">
  <h5 class="card-header">إضافة جديد</h5>
  <form class="card-body" method="post">
    <div class="row g-4">
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="text" class="form-control" name="username" value="<?php echo $username ?? '' ?>" placeholder="اسم المستخدم" required>
          <label>اسم المستخدم</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="email" class="form-control" name="email" value="<?php echo $email ?? '' ?>" placeholder="البريد الالكتروني" required>
          <label>البريد الالكتروني</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="password" class="form-control" name="password" placeholder="كلمة المرور" minlength="8" required>
          <label>كلمة المرور</label>
        </div>
        <small class="text-muted">8 أحرف على الأقل، حرف ورقم معاً</small>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <input type="password" class="form-control" name="confirm_password" placeholder="تأكيد كلمة المرور" required>
          <label>تأكيد كلمة المرور</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <select class="form-select" name="role">
            <option value="editor" <?php if ($role == "editor") echo "selected" ?>>editor — محتوى فقط</option>
            <option value="owner" <?php if ($role == "owner") echo "selected" ?>>owner — وصول كامل</option>
          </select><label>الصلاحية</label>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-floating form-floating-outline">
          <select class="form-select" name="status">
            <option value="active" <?php if ($status == "active") echo "selected" ?>>مفعّل</option>
            <option value="disabled" <?php if ($status == "disabled") echo "selected" ?>>معطّل</option>
          </select><label>الحالة</label>
        </div>
      </div>

      <div class="col-12" data-oj-perms>
        <?php adminPermsEnsure(); $__p = ['sections' => null, 'review' => 0]; $__all = $__p['sections'] === null; ?>
        <div class="oj-perms">
          <h6 class="mb-2"><i class="mdi mdi-shield-account-outline"></i> صلاحيات المحرّر</h6>
          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" name="perm_all" value="1" id="permAll" <?php if ($__all) echo 'checked'; ?>>
            <label class="form-check-label" for="permAll">كل أقسام المحتوى</label>
          </div>
          <div class="oj-perms-list" data-perm-list>
            <?php foreach (adminSections() as $__k => $__l): ?>
            <label class="form-check"><input class="form-check-input" type="checkbox" name="perm_sections[]" value="<?php echo $__k; ?>" <?php if ($__all || in_array($__k, (array) $__p['sections'], true)) echo 'checked'; ?>> <span class="form-check-label"><?php echo $__l; ?></span></label>
            <?php endforeach; ?>
          </div>
          <div class="form-check form-switch mt-3">
            <input class="form-check-input" type="checkbox" name="perm_review" value="1" id="permReview" <?php if (!empty($__p['review'])) echo 'checked'; ?>>
            <label class="form-check-label" for="permReview">مقالاته تحتاج موافقتي قبل النشر</label>
          </div>
          <small class="text-muted d-block mt-1">يكتب المحرّر المقال ويرسله للمراجعة، ويظهر لك بحالة «بانتظار المراجعة» لتنشره أنت. إن عدّل مقالاً منشوراً يعود للمراجعة.</small>
        </div>
      </div>
      <script>
      (function () {
        var role = document.querySelector('select[name="role"]'), box = document.querySelector('[data-oj-perms]'), all = document.getElementById('permAll'), list = document.querySelector('[data-perm-list]');
        function sync() { if (box && role) box.style.display = role.value === 'editor' ? '' : 'none'; if (list && all) list.style.opacity = all.checked ? '.5' : '1', list.querySelectorAll('input').forEach(function (i) { i.disabled = all.checked; }); }
        if (role) role.addEventListener('change', sync); if (all) all.addEventListener('change', sync); sync();
      })();
      </script>

    </div>
    <div class="pt-4">
      <?php $csrf->input(); ?>
      <button type="submit" name="submit" class="btn btn-primary"><i class="mdi mdi-plus"></i> حفظ</button>
    </div>
  </form>
</div>
