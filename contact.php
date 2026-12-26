<?php
require 'site_lib.php';

$success = '';
$error = '';
$name = $email = $subject = $message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send'])) {
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $email === '' || $subject === '' || $message === '') {
        $error = 'Please fill in all fields before sending.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($name) > 100 || strlen($email) > 150 || strlen($subject) > 150 || strlen($message) > 2000) {
        $error = 'One of the fields is too long.';
    } else {
        rate_limit('contact', client_ip(), 5, 3600);
        $st = $pdo->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)");
        if ($st->execute([$name, $email, $subject, $message])) {
            $success = 'Thanks! Your message has been sent. We will reply shortly.';
            $name = $email = $subject = $message = '';
        } else {
            $error = 'Something went wrong. Please try again.';
        }
    }
}

site_head('Contact Us', 'contact');
?>
<section class="page-hero">
  <div class="wrap">
    <h1>Contact Us</h1>
    <p>Questions about an order, catering, or feedback? We are here to help.</p>
  </div>
</section>

<div class="wrap contact-grid">
  <div class="info-card">
    <h3 style="font-size:20px;margin-bottom:4px">Get in Touch</h3>
    <div class="c-row"><div class="ic"><i class="fa-solid fa-location-dot"></i></div><div><h4>Location</h4><p>Motijheel, Dhaka, Bangladesh</p></div></div>
    <div class="c-row"><div class="ic"><i class="fa-solid fa-phone"></i></div><div><h4>Phone</h4><p>+880 1XXX-XXXXXX</p></div></div>
    <div class="c-row"><div class="ic"><i class="fa-solid fa-envelope"></i></div><div><h4>Email</h4><p>support@foodorder.local</p></div></div>
    <div class="c-row"><div class="ic"><i class="fa-solid fa-clock"></i></div><div><h4>Opening Hours</h4><p>Every day: 10:00 AM – 11:00 PM</p></div></div>
  </div>

  <div class="c-form">
    <h3 style="font-size:20px;margin-bottom:10px">Send a Message</h3>
    <?php if ($success !== ''): ?><div class="alert ok"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>

    <form method="POST" novalidate>
      <?= csrf_field() ?>
      <div class="c-two">
        <div>
          <label for="cName">Your Name</label>
          <input id="cName" type="text" name="name" placeholder="Rahim Uddin" value="<?= e($name) ?>" required>
        </div>
        <div>
          <label for="cEmail">Your Email</label>
          <input id="cEmail" type="email" name="email" placeholder="you@example.com" value="<?= e($email) ?>" required>
        </div>
      </div>
      <label for="cSub">Subject</label>
      <input id="cSub" type="text" name="subject" placeholder="Order issue / Feedback" value="<?= e($subject) ?>" required>

      <label for="cMsg">Message</label>
      <textarea id="cMsg" name="message" placeholder="Write your message here..." required><?= e($message) ?></textarea>

      <button class="btn" type="submit" name="send" style="width:100%;margin-top:16px">
        <i class="fa-solid fa-paper-plane"></i> Send Message
      </button>
    </form>
  </div>
</div>
<?php site_foot();