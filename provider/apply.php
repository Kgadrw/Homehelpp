<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

requireRole('provider');

$user_id   = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

// Fetch current user details for pre-filling
$user_stmt = $conn->prepare("SELECT name, email, phone FROM users WHERE id = ? LIMIT 1");
$user_stmt->bind_param('i', $user_id);
$user_stmt->execute();
$current_user = $user_stmt->get_result()->fetch_assoc();

// Check if already applied
$existing = $conn->prepare("
    SELECT id, status FROM job_applications
    WHERE provider_id = ? AND status NOT IN ('rejected','cancelled')
    LIMIT 1
");
$existing->bind_param('i', $user_id);
$existing->execute();
$active_app = $existing->get_result()->fetch_assoc();

// Fetch services
$services = $conn->query("
    SELECT * FROM services WHERE status='active'
    ORDER BY sort_order ASC, id ASC
")->fetch_all(MYSQLI_ASSOC);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();

    $service_id     = (int)($_POST['service_id']      ?? 0);
    $full_name      = sanitize($_POST['full_name']     ?? '');
    $phone          = sanitize($_POST['phone']         ?? '');
    $email          = sanitize($_POST['email']         ?? '');
    $home_address   = sanitize($_POST['home_address']  ?? '');
    $district       = sanitize($_POST['district']      ?? '');
    $dob            = sanitize($_POST['dob']           ?? '');
    $education      = sanitize($_POST['education']     ?? '');
    $experience     = sanitize($_POST['experience']    ?? '');
    $bio            = sanitize($_POST['bio']           ?? '');
    $availability   = sanitize($_POST['availability']  ?? '');
    $expected_pay   = sanitize($_POST['expected_pay']  ?? '');
    $languages      = sanitize($_POST['languages']     ?? '');
    $eligibility    = isset($_POST['eligibility_confirm']) ? 1 : 0;

    if (!$service_id || !$full_name || !$phone || !$home_address || !$district || !$dob || !$education || !$experience || !$availability) {
        $error = 'Please fill in all required fields.';
    } elseif (!$eligibility) {
        $error = 'You must confirm the eligibility requirements to submit your application.';
    } elseif ($active_app) {
        $error = 'You already have an active application. Please wait for it to be reviewed.';
    } else {
        $svc_stmt = $conn->prepare("SELECT name, icon FROM services WHERE id = ? LIMIT 1");
        $svc_stmt->bind_param('i', $service_id);
        $svc_stmt->execute();
        $svc = $svc_stmt->get_result()->fetch_assoc();
        $service_name = $svc ? $svc['name'] : 'Service';

        $upload_dir = '../uploads/applications/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

        $uploaded_files = [];
        $file_fields = ['police_clearance','application_letter','education_cert','reference_letter','national_id'];
        foreach ($file_fields as $field) {
            if (!empty($_FILES[$field]['name'])) {
                $ext      = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
                $allowed  = ['pdf','jpg','jpeg','png'];
                if (in_array($ext, $allowed)) {
                    $filename = $field . '_' . $user_id . '_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES[$field]['tmp_name'], $upload_dir . $filename)) {
                        $uploaded_files[$field] = $filename;
                    }
                }
            }
        }

        $location = $home_address;

        $stmt = $conn->prepare("
            INSERT INTO job_applications
                (provider_id, service_id, location, district, experience,
                 bio, availability, expected_pay, languages, status)
            VALUES (?,?,?,?,?,?,?,?,?,'pending')
        ");

        $bio_full  = "FULL NAME: {$full_name}\n";
        $bio_full .= "PHONE: {$phone}\n";
        $bio_full .= "EMAIL: {$email}\n";
        $bio_full .= "DOB: {$dob}\n";
        $bio_full .= "EDUCATION: {$education}\n";
        if (!empty($uploaded_files)) {
            $bio_full .= "DOCS: " . implode(', ', array_keys($uploaded_files)) . "\n";
        }
        $bio_full .= "\nABOUT: " . $bio;

        $stmt->bind_param('iisssssss',
            $user_id, $service_id, $location, $district,
            $experience, $bio_full, $availability, $expected_pay, $languages
        );

        if ($stmt->execute()) {
            $app_id = $conn->insert_id;

            $admin = $conn->query("SELECT id FROM users WHERE role='admin' LIMIT 1")->fetch_assoc();
            if ($admin) {
                logNotification($admin['id'], 'new_application',
                    "New job application from {$full_name} for {$service_name}.");
            }
            logNotification($user_id, 'application_submitted',
                'Your application has been submitted! Our team will review it and notify you by email.');

            flashSet('success', 'Your application has been submitted successfully! You will be notified after it is reviewed.');
            redirect(BASE_URL . '/my-applications');
        } else {
            $error = 'Something went wrong. Please try again.';
        }
    }
}

$notif_count = unreadNotifCount();

$job_options = ['Cleaning','Housekeeping','Chef','Cook'];
$education_options = ['Primary','Secondary','Diploma',"Bachelor's",'Other'];
$experience_options = ['Less than 1 year','1-2 years','3-5 years','5+ years'];
$districts = ['Gasabo','Kicukiro','Nyarugenge','Bugesera','Gatsibo','Kayonza',
    'Kirehe','Ngoma','Nyagatare','Rwamagana','Burera','Gakenke','Gicumbi',
    'Musanze','Rulindo','Gisagara','Huye','Kamonyi','Muhanga','Nyamagabe',
    'Nyanza','Nyaruguru','Ruhango','Karongi','Ngororero','Nyabihu','Nyamasheke',
    'Rubavu','Rutsiro','Rusizi'];

$flash = flashGet();

if (!function_exists('svc_icon')) {
    function svc_icon($name) {
        $n = strtolower((string)$name);
        if (strpos($n,'chef') !== false || strpos($n,'cook') !== false) return 'chef-hat';
        if (strpos($n,'clean') !== false)                               return 'sparkles';
        if (strpos($n,'house') !== false)                               return 'house';
        if (strpos($n,'laundry') !== false)                             return 'shirt';
        if (strpos($n,'garden') !== false)                              return 'flower-2';
        if (strpos($n,'nanny') !== false || strpos($n,'child') !== false) return 'baby';
        return 'briefcase';
    }
}

$ico_tones = ['', 'green', 'amber', 'violet', 'pink', 'teal'];

$page_title          = 'Apply for a Job';
$dash_role           = 'provider';
$dash_page           = 'apply';
$page_heading        = 'Apply';
$topbar_action_href  = BASE_URL . '/my-applications';
$topbar_action_label = 'My Applications';
$topbar_action_icon  = 'folder';
?>
<?php include __DIR__ . '/../includes/dash-head.php'; ?>
</head>
<body>
<?php include __DIR__ . '/../includes/dash-sidebar.php'; ?>

<div class="ap-page bs-page">
  <header class="bk-hero">
    <h1 class="bk-title">Apply</h1>
  </header>

  <?php if($error): ?>
    <div class="flash flash-error"><i data-lucide="triangle-alert"></i><span><?= e($error) ?></span></div>
  <?php endif; ?>

  <?php if($flash): ?>
    <div class="flash flash-<?= ($flash['type'] ?? 'success') === 'error' ? 'error' : 'success' ?>">
      <i data-lucide="<?= ($flash['type'] ?? 'success') === 'error' ? 'triangle-alert' : 'circle-check' ?>"></i>
      <span><?= e($flash['message']) ?></span>
    </div>
  <?php endif; ?>

  <?php if($active_app): ?>
    <div class="ap-banner">
      <div>
        <strong>You already have an active application</strong>
        <span>Status: <?= e(ucfirst(str_replace('_',' ',$active_app['status']))) ?> — wait for review before applying again.</span>
      </div>
      <a href="<?= BASE_URL ?>/my-applications" class="bs-btn-back">View application</a>
    </div>
  <?php endif; ?>

  <?php if(!$active_app): ?>
  <div class="bs-steps" id="apSteps" aria-label="Progress">
    <?php foreach(['Job role','Personal','Experience','Documents','Confirm'] as $i=>$lbl): ?>
      <div class="bs-step<?= $i===0?' is-active':'' ?>" data-step-chip="<?= $i+1 ?>"><?= $lbl ?></div>
    <?php endforeach; ?>
  </div>

  <form method="POST" id="applyForm" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>"/>
    <input type="hidden" name="service_id" id="serviceIdInput" value=""/>
    <div class="ap-error" id="stepError"><i data-lucide="triangle-alert"></i><span></span></div>

    <!-- Step 1: Job role -->
    <div class="ap-panel is-on" data-step="1">
      <h2 class="bs-q">Job role</h2>
      <p class="bs-hint">Select the category you want to apply for</p>
      <div class="st-group">
        <?php if(!empty($services)): ?>
          <?php foreach($services as $idx => $svc):
            $tone = $ico_tones[$idx % count($ico_tones)];
          ?>
            <label class="bs-check-row">
              <input type="radio" name="service_display" value="<?= (int)$svc['id'] ?>"
                onchange="document.getElementById('serviceIdInput').value=this.value;hideStepError()"/>
              <span class="bs-check-ico<?= $tone ? ' '.$tone : '' ?>"><i data-lucide="<?= svc_icon($svc['name']) ?>"></i></span>
              <span class="bs-check-body"><strong><?= e($svc['name']) ?></strong></span>
              <span class="bs-check-mark"><i data-lucide="check"></i></span>
            </label>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="bs-field">
            <label>Job applied for</label>
            <select name="job_type" data-glass>
              <option value="">Select...</option>
              <?php foreach($job_options as $jo): ?>
                <option value="<?= e($jo) ?>"><?= e($jo) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Step 2: Personal -->
    <div class="ap-panel" data-step="2">
      <h2 class="bs-q">Personal information</h2>
      <p class="bs-hint">Use the same details as on your national ID</p>

      <p class="st-label">Identity &amp; contact</p>
      <div class="st-group">
        <div class="bs-field">
          <label>Full name (as on ID)</label>
          <input type="text" name="full_name" value="<?= e($current_user['name'] ?? '') ?>"
            placeholder="Enter your full legal name" required/>
        </div>
        <div class="bs-field">
          <label>Date of birth</label>
          <input type="date" name="dob" required/>
        </div>
        <div class="bs-field">
          <label>Phone number</label>
          <input type="tel" name="phone" value="<?= e($current_user['phone'] ?? '') ?>"
            placeholder="0781234567" required/>
        </div>
        <div class="bs-field">
          <label>Email address <span class="st-opt">Optional</span></label>
          <input type="email" name="email" value="<?= e($current_user['email'] ?? '') ?>"
            placeholder="you@example.com"/>
        </div>
      </div>

      <p class="st-label">Location</p>
      <div class="st-group">
        <div class="bs-field">
          <label>Home address (sector)</label>
          <input type="text" name="home_address" placeholder="e.g. Kimironko Sector" required/>
        </div>
        <div class="bs-field">
          <label>District</label>
          <select name="district" data-glass required>
            <option value="">Select district...</option>
            <?php foreach($districts as $d): ?>
              <option value="<?= e($d) ?>"><?= e($d) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <p class="st-label">Education &amp; experience</p>
      <div class="st-group">
        <div class="bs-field">
          <label>Level of education</label>
          <select name="education" data-glass required>
            <option value="">Select education level...</option>
            <?php foreach($education_options as $ed): ?>
              <option value="<?= e($ed) ?>"><?= e($ed) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bs-field">
          <label>Years of experience</label>
          <select name="experience" data-glass required>
            <option value="">Select experience...</option>
            <?php foreach($experience_options as $ex): ?>
              <option value="<?= e($ex) ?>"><?= e($ex) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <!-- Step 3: Experience -->
    <div class="ap-panel" data-step="3">
      <h2 class="bs-q">Experience &amp; availability</h2>
      <p class="bs-hint">Help employers understand your background</p>

      <div class="st-group">
        <div class="bs-field">
          <label>Describe your work experience</label>
          <textarea name="bio" rows="5"
            placeholder="Example: I have worked as a nanny for two families in Kigali for 3 years..."
            maxlength="600" oninput="updateCount(this,'expCount')" required></textarea>
          <div class="ap-char"><span id="expCount">0</span>/600</div>
        </div>
      </div>

      <div class="st-group">
        <div class="bs-field">
          <label>Availability</label>
          <select name="availability" data-glass required>
            <option value="">Select...</option>
            <option value="Full-time">Full-time (Mon–Fri)</option>
            <option value="Part-time mornings">Part-time — Mornings</option>
            <option value="Part-time evenings">Part-time — Evenings</option>
            <option value="Weekends only">Weekends only</option>
            <option value="Live-in">Live-in (permanent)</option>
            <option value="Flexible">Flexible / Any time</option>
          </select>
        </div>
        <div class="bs-field">
          <label>Expected monthly pay (RWF) <span class="st-opt">Optional</span></label>
          <input type="text" name="expected_pay" placeholder="e.g. 80,000 RWF"/>
        </div>
        <div class="bs-field">
          <label>Languages you speak <span class="st-opt">Optional</span></label>
          <input type="text" name="languages" placeholder="e.g. Kinyarwanda, French, English"/>
        </div>
      </div>
    </div>

    <!-- Step 4: Documents -->
    <div class="ap-panel" data-step="4">
      <h2 class="bs-q">Required documents</h2>
      <p class="bs-hint">PDF, JPG or PNG · Max 5MB each</p>
      <div class="st-group">
        <?php
        $uploads = [
          ['police_clearance','Police clearance certificate'],
          ['application_letter','Job application letter'],
          ['education_cert','Education certificate'],
          ['reference_letter','Reference letter'],
          ['national_id','National ID (Indangamuntu)'],
        ];
        foreach ($uploads as [$name,$label]):
        ?>
        <label class="ap-upload" data-upload="<?= $name ?>">
          <input type="file" name="<?= $name ?>" accept=".pdf,.jpg,.jpeg,.png" required
            onchange="markUpload(this)"/>
          <span class="ap-upload-mark"><i data-lucide="check"></i></span>
          <span class="ap-upload-body">
            <strong><?= $label ?></strong>
            <span class="file-name">Tap to upload · PDF / JPG / PNG</span>
          </span>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Step 5: Confirm -->
    <div class="ap-panel" data-step="5">
      <h2 class="bs-q">Eligibility confirmation</h2>
      <p class="bs-hint">We partner with skilled people who deliver quality home services with pride.</p>

      <div class="st-group">
        <?php
        $elig = [
          'Committed to delivering quality service',
          'Proven experience in domestic work',
          'Reliable, honest, and professional',
          'Good communication skills',
          'Able to perform household tasks',
          'Can provide valid identification',
          'Willing to undergo background verification',
          'Accept HomeHelp Terms and Code of Conduct',
        ];
        foreach ($elig as $item):
        ?>
          <div class="ap-elig-item"><i data-lucide="circle-check"></i><span><?= $item ?></span></div>
        <?php endforeach; ?>
      </div>

      <label class="ap-confirm">
        <input type="checkbox" name="eligibility_confirm" id="eligibilityCheck" required/>
        <span><strong>I confirm</strong> that I meet the requirements above and agree to HomeHelp’s Terms and Code of Conduct.</span>
      </label>
    </div>

    <div class="ap-nav bs-nav">
      <button type="button" class="bs-btn-back" id="prevBtn" hidden><i data-lucide="arrow-left"></i> Back</button>
      <a href="<?= BASE_URL ?>/provider-dashboard" class="bs-btn-back" id="cancelBtn">Cancel</a>
      <button type="button" class="bs-btn-next" id="nextBtn">Continue <i data-lucide="arrow-right"></i></button>
      <button type="submit" class="bs-btn-next" id="submitBtn" hidden>
        <span id="btnText">Submit application</span> <i data-lucide="send"></i>
      </button>
    </div>
  </form>

  <div class="ap-tips">
    <p class="st-label">Tips for approval</p>
    <div class="st-group">
      <div class="ap-elig-item"><i data-lucide="check"></i><span>Use your legal name exactly as on your national ID.</span></div>
      <div class="ap-elig-item"><i data-lucide="check"></i><span>Upload clear, readable document scans.</span></div>
      <div class="ap-elig-item"><i data-lucide="check"></i><span>Describe real experience with roles and duration.</span></div>
    </div>
    <p class="st-label">After you submit</p>
    <div class="st-group">
      <div class="ap-elig-item"><i data-lucide="mail"></i><span>You’ll get an email confirmation once your application is received.</span></div>
      <div class="ap-elig-item"><i data-lucide="search"></i><span>Our team reviews documents and may contact you for verification.</span></div>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
function updateCount(el,spanId){
  var n=document.getElementById(spanId);
  if(n) n.textContent=el.value.length;
}
function markUpload(input){
  var box=input.closest('.ap-upload');
  if(!box) return;
  var nameEl=box.querySelector('.file-name');
  if(input.files && input.files[0]){
    box.classList.add('is-done');
    if(nameEl) nameEl.textContent=input.files[0].name;
    hideStepError();
  } else {
    box.classList.remove('is-done');
    if(nameEl) nameEl.textContent='Tap to upload · PDF / JPG / PNG';
  }
}

var currentStep=1;
var totalSteps=5;
var applyForm=document.getElementById('applyForm');
var nextBtn=document.getElementById('nextBtn');
var prevBtn=document.getElementById('prevBtn');
var submitBtn=document.getElementById('submitBtn');
var cancelBtn=document.getElementById('cancelBtn');
var stepError=document.getElementById('stepError');

function hideStepError(){
  if(!stepError) return;
  stepError.classList.remove('is-on');
}
function showStepError(msg){
  if(!stepError) return;
  stepError.querySelector('span').textContent=msg;
  stepError.classList.add('is-on');
  if(window.lucide) lucide.createIcons();
  stepError.scrollIntoView({behavior:'smooth',block:'nearest'});
}

function showStep(step){
  currentStep=step;
  document.querySelectorAll('.ap-panel').forEach(function(el){
    el.classList.toggle('is-on', Number(el.dataset.step)===step);
  });
  document.querySelectorAll('[data-step-chip]').forEach(function(chip){
    var n=Number(chip.dataset.stepChip);
    chip.classList.toggle('is-active', n===step);
    chip.classList.toggle('is-done', n<step);
  });
  if(prevBtn) prevBtn.hidden=step===1;
  if(cancelBtn) cancelBtn.hidden=step!==1;
  if(nextBtn) nextBtn.hidden=step===totalSteps;
  if(submitBtn) submitBtn.hidden=step!==totalSteps;
  hideStepError();
  if(window.lucide) lucide.createIcons();
  window.scrollTo({top:0,behavior:'smooth'});
}

function validateStep(step){
  if(step===1){
    if(!document.getElementById('serviceIdInput').value){
      showStepError('Please select the job role you want to apply for.');
      return false;
    }
    return true;
  }
  if(step===2){
    var fields=['full_name','phone','dob','home_address','district','education','experience'];
    for(var i=0;i<fields.length;i++){
      var el=applyForm.querySelector('[name="'+fields[i]+'"]');
      if(!el || !String(el.value||'').trim()){
        showStepError('Please complete all required personal information fields.');
        if(el) el.focus();
        return false;
      }
    }
    return true;
  }
  if(step===3){
    var bio=applyForm.querySelector('[name="bio"]');
    var availability=applyForm.querySelector('[name="availability"]');
    if(!bio || !String(bio.value||'').trim()){
      showStepError('Please describe your work experience.');
      if(bio) bio.focus();
      return false;
    }
    if(!availability || !availability.value){
      showStepError('Please select your availability.');
      if(availability) availability.focus();
      return false;
    }
    return true;
  }
  if(step===4){
    var files=['police_clearance','application_letter','education_cert','reference_letter','national_id'];
    for(var j=0;j<files.length;j++){
      var input=applyForm.querySelector('[name="'+files[j]+'"]');
      if(!input || !input.files || !input.files.length){
        showStepError('Please upload all required documents before continuing.');
        return false;
      }
    }
    return true;
  }
  if(step===5){
    var chk=document.getElementById('eligibilityCheck');
    if(!chk || !chk.checked){
      showStepError('Please confirm the eligibility requirements to submit.');
      return false;
    }
    return true;
  }
  return true;
}

if(applyForm){
  nextBtn.addEventListener('click',function(){
    if(!validateStep(currentStep)) return;
    if(currentStep<totalSteps) showStep(currentStep+1);
  });
  prevBtn.addEventListener('click',function(){
    if(currentStep>1) showStep(currentStep-1);
  });
  applyForm.addEventListener('submit',function(e){
    if(!validateStep(1)||!validateStep(2)||!validateStep(3)||!validateStep(4)||!validateStep(5)){
      e.preventDefault();
      return;
    }
    submitBtn.classList.add('loading');
    document.getElementById('btnText').textContent='Submitting...';
  });
  showStep(1);
}
</script>

<?php include __DIR__ . '/../includes/dash-end.php'; ?>
