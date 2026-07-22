<?php
/**
 * InvoiceFlow - FAQ
 * File: InvoiceFlow/faq.php
 */
require_once __DIR__ . '/config/app.php';
$pageTitle = 'FAQ';

$faqs = [
    [
        'q' => 'Do I need an account to create an invoice?',
        'a' => 'No. Click "Create New Invoice" and you can build, preview, download, print and send an invoice with no sign-up. Guest invoices are tied to a temporary session that expires after 1 hour.',
    ],
    [
        'q' => 'What happens to my guest invoices after the session expires?',
        'a' => 'They\'re automatically deleted, along with any business/customer/product info you entered for that session. Subscribe to keep everything permanently.',
    ],
    [
        'q' => 'How many invoices can I create without subscribing?',
        'a' => 'Up to 3 invoices per 1-hour guest session. Subscribing removes this limit entirely.',
    ],
    [
        'q' => 'What\'s the difference between the Single User and Business plans?',
        'a' => 'Single User is built for one person managing their own invoicing. Business plans support team accounts with additional users and roles.',
    ],
    [
        'q' => 'Can I accept online payments through InvoiceFlow?',
        'a' => 'Yes — subscribed accounts can attach a secure payment link to any invoice, powered by Paystack. Guest invoices do not include payment links.',
    ],
    [
        'q' => 'Can I cancel or change my plan later?',
        'a' => 'Yes, from your account settings once subscribed. Changes take effect at the start of your next billing cycle.',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="<?= APP_URL ?>/assets/css/landing.css" rel="stylesheet">
</head>
<body class="if-public">
<?php require __DIR__ . '/includes/public_nav.php'; ?>

<header class="if-hero" style="padding:3.5rem 1rem 3rem;">
  <div class="container">
    <h1 style="font-size:2.2rem;">Frequently Asked Questions</h1>
    <p class="if-subtitle">Everything you need to know about guest invoices and subscriptions.</p>
  </div>
</header>

<section class="container my-5" style="max-width:720px;">
  <div class="accordion" id="faqAccordion">
    <?php foreach ($faqs as $i => $faq): ?>
    <div class="accordion-item border-0 mb-3 rounded-4 overflow-hidden shadow-sm">
      <h2 class="accordion-header">
        <button class="accordion-button <?= $i === 0 ? '' : 'collapsed' ?> fw-semibold" type="button"
                data-bs-toggle="collapse" data-bs-target="#faq<?= $i ?>">
          <?= e($faq['q']) ?>
        </button>
      </h2>
      <div id="faq<?= $i ?>" class="accordion-collapse collapse <?= $i === 0 ? 'show' : '' ?>" data-bs-parent="#faqAccordion">
        <div class="accordion-body text-muted"><?= e($faq['a']) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/public_footer.php'; ?>
</body>
</html>
