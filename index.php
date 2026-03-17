<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Config
define('MOLLIE_API_KEY', 'live_aa3KqeyDHS8Gc2SAeWxv2wMdhKK2Qu');
define('WHATSAPP_NUMBER', '32492564258');

// Route
$path = $_SERVER['REQUEST_URI'] ?? '/';

if ($path === '/create-payment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    createPayment();
} elseif (strpos($path, '/confirmation') !== false) {
    handleConfirmation();
} else {
    echo json_encode(['status' => 'Centre Ville Livraison API ok']);
}

function createPayment() {
    $data = json_decode(file_get_contents('php://input'), true);

    if (!$data || !isset($data['amount']) || !isset($data['name'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Données manquantes']);
        return;
    }

    $amount  = number_format(floatval($data['amount']), 2, '.', '');
    $name    = htmlspecialchars($data['name']);
    $phone   = htmlspecialchars($data['phone'] ?? '');
    $adresse = htmlspecialchars($data['adresse'] ?? '');
    $lignes  = htmlspecialchars($data['lignes'] ?? '');
    $notes   = htmlspecialchars($data['notes'] ?? '');
    $total   = htmlspecialchars($data['total'] ?? $amount . ' €');

    // Encode order info in metadata
    $metadata = json_encode([
        'name'    => $name,
        'phone'   => $phone,
        'adresse' => $adresse,
        'lignes'  => $lignes,
        'notes'   => $notes,
        'total'   => $total
    ]);

    // Get base URL for redirect
    $protocol = isset($_SERVER['HTTPS']) ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'];
    $redirect = $protocol . '://' . $host . '/confirmation?order=' . urlencode($metadata);

    // Call Mollie API
    $payload = json_encode([
        'amount' => [
            'currency' => 'EUR',
            'value'    => $amount
        ],
        'description'  => 'Commande CVL Ristorante - ' . $name,
        'redirectUrl'  => $redirect,
        'webhookUrl'   => $protocol . '://' . $host . '/webhook',
        'metadata'     => $metadata,
        'method'       => ['bancontact', 'applepay', 'googlepay', 'creditcard', 'ideal']
    ]);

    $ch = curl_init('https://api.mollie.com/v2/payments');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . MOLLIE_API_KEY,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 201) {
        http_response_code(500);
        echo json_encode(['error' => 'Erreur Mollie', 'details' => $response]);
        return;
    }

    $payment = json_decode($response, true);

    if (!isset($payment['_links']['checkout']['href'])) {
        http_response_code(500);
        echo json_encode(['error' => 'Lien de paiement non trouve']);
        return;
    }

    echo json_encode([
        'checkoutUrl' => $payment['_links']['checkout']['href'],
        'paymentId'   => $payment['id']
    ]);
}

function handleConfirmation() {
    $orderJson = urldecode($_GET['order'] ?? '');
    $order     = json_decode($orderJson, true);

    if (!$order) {
        echo '<p>Commande introuvable.</p>';
        return;
    }

    $name    = $order['name']    ?? '';
    $phone   = $order['phone']   ?? '';
    $adresse = $order['adresse'] ?? '';
    $lignes  = $order['lignes']  ?? '';
    $notes   = $order['notes']   ?? '';
    $total   = $order['total']   ?? '';

    // Build WhatsApp message
    $msg = "NOUVELLE COMMANDE - PAIEMENT MOLLIE\n" .
           "================================\n" .
           "Client: " . $name . "\n" .
           "Tel: " . $phone . "\n" .
           "Adresse: " . $adresse . "\n" .
           "================================\n" .
           "COMMANDE:\n" . $lignes .
           "================================\n" .
           "TOTAL: " . $total . "\n" .
           ($notes ? "Notes: " . $notes : "");

    $waUrl = "https://wa.me/" . WHATSAPP_NUMBER . "?text=" . rawurlencode($msg);

    // Redirect page with auto WhatsApp + redirect back to site
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Paiement confirmé — Centre Ville Livraison</title>
<style>
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family: sans-serif; background: #F5E8E6; display:flex; align-items:center; justify-content:center; min-height:100vh; }
  .card { background:white; border-radius:16px; padding:2.5rem; max-width:420px; width:90%; text-align:center; box-shadow:0 10px 40px rgba(0,0,0,0.1); }
  .icon { font-size:4rem; margin-bottom:1rem; }
  h1 { font-size:1.6rem; color:#1C1C1C; margin-bottom:0.5rem; }
  p { color:#555; font-size:0.95rem; line-height:1.6; margin-bottom:1.5rem; }
  .total { font-size:2rem; font-weight:700; color:#C0392B; margin:1rem 0; }
  .btn { display:block; background:#C0392B; color:white; padding:1rem; border-radius:8px; text-decoration:none; font-weight:600; margin-bottom:0.8rem; transition:background 0.2s; }
  .btn:hover { background:#96281B; }
  .btn-back { background:#1C1C1C; }
  .counter { font-size:0.82rem; color:#888; margin-top:1rem; }
</style>
</head>
<body>
<div class="card">
  <div class="icon">🎉</div>
  <h1>Paiement confirmé !</h1>
  <p>Merci <strong><?= htmlspecialchars($name) ?></strong> pour votre commande !</p>
  <div class="total"><?= htmlspecialchars($total) ?></div>
  <p>Votre commande est en cours de préparation. Nous vous contactons au <strong><?= htmlspecialchars($phone) ?></strong> pour confirmer la livraison.</p>
  <a href="<?= $waUrl ?>" class="btn" id="waBtn">📱 Confirmer sur WhatsApp</a>
  <div class="counter" id="counter">Redirection automatique dans <span id="sec">5</span> secondes...</div>
</div>
<script>
  // Auto open WhatsApp
  setTimeout(function() {
    window.location.href = "<?= $waUrl ?>";
  }, 1500);

  // Countdown
  var s = 5;
  var t = setInterval(function() {
    s--;
    document.getElementById('sec').textContent = s;
    if (s <= 0) {
      clearInterval(t);
      window.location.href = "<?= $waUrl ?>";
    }
  }, 1000);
</script>
</body>
</html>
<?php
}
?>
