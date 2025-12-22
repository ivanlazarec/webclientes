<?php
$dbConfig = [
  'host' => '127.0.0.1',
  'name' => 'u460517132_39vtc',
  'user' => 'u460517132_o6iFe',
  'pass' => '1NNNYipmXc',
  'charset' => 'utf8'
];
if (!defined('MERCADOPAGO_PUBLIC_KEY')) {
  define('MERCADOPAGO_PUBLIC_KEY', 'APP_USR-a887028f-adb2-4729-855d-fbdec882fc1b');
}

if (!defined('MERCADOPAGO_ACCESS_TOKEN')) {
  define('MERCADOPAGO_ACCESS_TOKEN', 'APP_USR-3853830053709372-122216-68ece80dcbc1e1d6339120312e68bdbe-244093336');
}

function db_connect($config) {
  $mysqli = mysqli_connect($config['host'], $config['user'], $config['pass'], $config['name']);
  if (!$mysqli) {
    return null;
  }
  mysqli_set_charset($mysqli, $config['charset']);
  return $mysqli;
}

function ensure_tables($mysqli) {
  $errors = [];
  $queries = [
    'cabana_pricing' => "CREATE TABLE IF NOT EXISTS cabana_pricing (
      id INT PRIMARY KEY,
      price_per_person DECIMAL(10,2) NOT NULL DEFAULT 0,
      min_nights INT NOT NULL DEFAULT 1,
      deposit_percent INT NOT NULL DEFAULT 0,
      extra_guest DECIMAL(10,2) NOT NULL DEFAULT 0,
      weekly_discount INT NOT NULL DEFAULT 0,
      monthly_discount INT NOT NULL DEFAULT 0,
      notes TEXT,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8",
    'cabana_coupons' => "CREATE TABLE IF NOT EXISTS cabana_coupons (
      id INT AUTO_INCREMENT PRIMARY KEY,
      code VARCHAR(50) NOT NULL UNIQUE,
      percent INT NOT NULL DEFAULT 0,
      usage_limit INT NOT NULL DEFAULT 0,
      uses INT NOT NULL DEFAULT 0,
      expires DATE NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8",
    'cabana_reservations' => "CREATE TABLE IF NOT EXISTS cabana_reservations (
      id INT AUTO_INCREMENT PRIMARY KEY,
      check_in DATE NOT NULL,
      check_out DATE NOT NULL,
      guests INT NOT NULL DEFAULT 1,
      status VARCHAR(20) NOT NULL DEFAULT 'pendiente',
      guest_name VARCHAR(120) NOT NULL,
      guest_last_name VARCHAR(120) NOT NULL,
      guest_dni VARCHAR(50) NOT NULL,
      guest_phone VARCHAR(50) NOT NULL,
      guest_email VARCHAR(160) NULL,
      deposit_paid VARCHAR(5) NOT NULL DEFAULT 'no',
      internal_notes TEXT,
      coupon_code VARCHAR(50) NULL,
      source VARCHAR(20) NOT NULL DEFAULT 'public',
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
  ];

  foreach ($queries as $table => $sql) {
    if (!$mysqli->query($sql)) {
      $errors[] = "Error creando tabla {$table}: {$mysqli->error}";
    }
  }

  return $errors;
}

function json_response($payload, $status = 200) {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($payload);
  exit;
}

function fetch_pricing($mysqli) {
  $result = $mysqli->query('SELECT * FROM cabana_pricing WHERE id = 1 LIMIT 1');
  if ($result && $row = $result->fetch_assoc()) {
    return [
      'price_per_person' => (float) $row['price_per_person'],
      'min_nights' => (int) $row['min_nights'],
      'deposit_percent' => (int) $row['deposit_percent'],
      'extra_guest' => (float) $row['extra_guest'],
      'weekly_discount' => (int) $row['weekly_discount'],
      'monthly_discount' => (int) $row['monthly_discount'],
      'notes' => $row['notes'] ?? ''
    ];
  }
  $mysqli->query('INSERT IGNORE INTO cabana_pricing (id) VALUES (1)');
  $result = $mysqli->query('SELECT * FROM cabana_pricing WHERE id = 1 LIMIT 1');
  if ($result && $row = $result->fetch_assoc()) {
    return [
      'price_per_person' => (float) $row['price_per_person'],
      'min_nights' => (int) $row['min_nights'],
      'deposit_percent' => (int) $row['deposit_percent'],
      'extra_guest' => (float) $row['extra_guest'],
      'weekly_discount' => (int) $row['weekly_discount'],
      'monthly_discount' => (int) $row['monthly_discount'],
      'notes' => $row['notes'] ?? ''
    ];
  }
  return [];
}

function calculate_pricing($pricing, $checkIn, $checkOut, $guests, $couponPercent) {
  $nights = (int) ceil((strtotime($checkOut) - strtotime($checkIn)) / (60 * 60 * 24));
  $nights = max($nights, 0);
  $base = $nights * $guests * (float) ($pricing['price_per_person'] ?? 0);
  $discount = 0;
  if ($nights >= 30) {
    $discount = (int) ($pricing['monthly_discount'] ?? 0);
  } elseif ($nights >= 7) {
    $discount = (int) ($pricing['weekly_discount'] ?? 0);
  }
  $total = $base * (1 - $discount / 100);
  if ($couponPercent > 0) {
    $total *= 1 - $couponPercent / 100;
  }
  $deposit = $total * ((int) ($pricing['deposit_percent'] ?? 0)) / 100;
  return [
    'total' => max($total, 0),
    'deposit' => max($deposit, 0)
  ];
}

function create_mp_preference($reservationId, $guestName, $guestLastName, $guestEmail, $depositAmount, $returnBaseUrl) {
  if ($depositAmount <= 0) {
    return null;
  }

  $payload = [
    'items' => [
      [
        'title' => 'Seña de reserva',
        'quantity' => 1,
        'currency_id' => 'ARS',
        'unit_price' => round($depositAmount, 2)
      ]
    ],
    'payer' => [
      'name' => $guestName,
      'surname' => $guestLastName,
      'email' => $guestEmail
    ],
    'external_reference' => (string) $reservationId,
    'back_urls' => [
      'success' => $returnBaseUrl . '/gracias.php',
      'failure' => $returnBaseUrl . '/gracias.php',
      'pending' => $returnBaseUrl . '/gracias.php'
    ],
    'auto_return' => 'approved'
  ];

  $ch = curl_init('https://api.mercadopago.com/checkout/preferences');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
      'Content-Type: application/json',
      'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN
    ],
    CURLOPT_POSTFIELDS => json_encode($payload)
  ]);
  $response = curl_exec($ch);
  $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  if ($status >= 200 && $status < 300 && $response) {
    $data = json_decode($response, true);
    if (is_array($data) && isset($data['init_point'])) {
      return $data['init_point'];
    }
  }

  return null;
}

function fetch_coupons($mysqli) {
  $coupons = [];
  $result = $mysqli->query('SELECT * FROM cabana_coupons ORDER BY created_at DESC');
  if ($result) {
    while ($row = $result->fetch_assoc()) {
      $coupons[] = [
        'id' => (int) $row['id'],
        'code' => $row['code'],
        'percent' => (int) $row['percent'],
        'limit' => (int) $row['usage_limit'],
        'uses' => (int) $row['uses'],
        'expires' => $row['expires']
      ];
    }
  }
  return $coupons;
}

function fetch_reservations($mysqli) {
  $reservations = [];
  $result = $mysqli->query('SELECT * FROM cabana_reservations ORDER BY check_in ASC');
  if ($result) {
    while ($row = $result->fetch_assoc()) {
      $reservations[] = [
        'id' => (int) $row['id'],
        'checkIn' => $row['check_in'],
        'checkOut' => $row['check_out'],
        'guests' => (int) $row['guests'],
        'status' => $row['status'],
        'guestName' => $row['guest_name'],
        'guestLastName' => $row['guest_last_name'],
        'guestDni' => $row['guest_dni'],
        'guestPhone' => $row['guest_phone'],
        'guestEmail' => $row['guest_email'],
        'depositPaid' => $row['deposit_paid'],
        'internalNotes' => $row['internal_notes'],
        'couponCode' => $row['coupon_code'],
        'source' => $row['source']
      ];
    }
  }
  return $reservations;
}

if (isset($_GET['action']) || isset($_POST['action'])) {
  $mysqli = db_connect($dbConfig);
  if (!$mysqli) {
    json_response(['ok' => false, 'message' => 'No se pudo conectar a la base de datos.'], 500);
  }
  $tableErrors = ensure_tables($mysqli);
  if (!empty($tableErrors)) {
    json_response(['ok' => false, 'message' => implode(' | ', $tableErrors)], 500);
  }
  $action = $_GET['action'] ?? $_POST['action'];
  $input = json_decode(file_get_contents('php://input'), true);
  if (!is_array($input)) {
    $input = $_POST;
  }

  if ($action === 'bootstrap') {
    json_response([
      'ok' => true,
      'pricing' => fetch_pricing($mysqli),
      'coupons' => fetch_coupons($mysqli),
      'reservations' => fetch_reservations($mysqli)
    ]);
  }

  if ($action === 'add_public_reservation') {
    $checkIn = $input['check_in'] ?? '';
    $checkOut = $input['check_out'] ?? '';
    $guests = (int) ($input['guests'] ?? 0);
    $adults = isset($input['adults']) ? (int) $input['adults'] : null;
    $minors = isset($input['minors']) ? (int) $input['minors'] : null;
    if ($adults !== null || $minors !== null) {
      $guests = max(($adults ?? 0) + ($minors ?? 0), 0);
    }
    $guestName = $input['guest_name'] ?? '';
    $guestLastName = $input['guest_last_name'] ?? '';
    $guestDni = $input['guest_dni'] ?? '';
    $guestPhone = $input['guest_phone'] ?? '';
    $guestEmail = $input['guest_email'] ?? '';
    $paymentMethod = $input['payment_method'] ?? 'pay';
    $stmt = $mysqli->prepare(
      'SELECT COUNT(*) as total FROM cabana_reservations WHERE NOT (check_out <= ? OR check_in >= ?)'
    );
    $stmt->bind_param('ss', $checkIn, $checkOut);
    $stmt->execute();
    $stmt->bind_result($total);
    $stmt->fetch();
    $stmt->close();
    if ($total > 0) {
      json_response(['ok' => false, 'message' => 'Las fechas seleccionadas no están disponibles.'], 400);
    }

    $couponCode = strtoupper(trim($input['coupon_code'] ?? ''));
    $validCouponCode = null;
    $couponPercent = 0;
    if ($couponCode !== '') {
      $stmt = $mysqli->prepare('SELECT id, usage_limit, uses, expires, percent FROM cabana_coupons WHERE code = ? LIMIT 1');
      $stmt->bind_param('s', $couponCode);
      $stmt->execute();
      $result = $stmt->get_result();
      if ($result && $coupon = $result->fetch_assoc()) {
        $expires = $coupon['expires'];
        $notExpired = !$expires || $expires >= date('Y-m-d');
        $canUse = ($coupon['usage_limit'] === 0) || ($coupon['uses'] < $coupon['usage_limit']);
        if ($notExpired && $canUse) {
          $validCouponCode = $couponCode;
          $couponPercent = (int) $coupon['percent'];
          $update = $mysqli->prepare('UPDATE cabana_coupons SET uses = uses + 1 WHERE id = ?');
          $update->bind_param('i', $coupon['id']);
          $update->execute();
          $update->close();
        }
      }
      $stmt->close();
    }
    if ($guests < 1 || $guests > 4) {
      json_response(['ok' => false, 'message' => 'La reserva admite hasta 4 personas en total.'], 400);
    }

    $notes = trim($input['notes'] ?? '');
    $arrival = trim($input['arrival'] ?? '');
    $checkInTime = trim($input['check_in_time'] ?? '');
    $checkOutTime = trim($input['check_out_time'] ?? '');
    $internalParts = [];
    if ($adults !== null || $minors !== null) {
      $internalParts[] = 'Mayores: ' . ($adults ?? 0) . ' · Menores: ' . ($minors ?? 0);
    }
    if ($arrival !== '') {
      $internalParts[] = "Hora estimada de llegada: {$arrival}";
    }
    if ($checkInTime !== '') {
      $internalParts[] = "Hora deseada de ingreso: {$checkInTime}";
    }
    if ($checkOutTime !== '') {
      $internalParts[] = "Hora deseada de salida: {$checkOutTime}";
    }
    if ($paymentMethod === 'hold') {
      $internalParts[] = 'Modalidad: Pre-reserva, coordinar pago con el dueño.';
    } else {
      $internalParts[] = 'Modalidad: Pago online de seña.';
    }
    if ($notes !== '') {
      $internalParts[] = "Comentarios: {$notes}";
    }
    $internalNotes = implode(' · ', $internalParts);
    $stmt = $mysqli->prepare(
      'INSERT INTO cabana_reservations (check_in, check_out, guests, status, guest_name, guest_last_name, guest_dni, guest_phone, guest_email, deposit_paid, internal_notes, coupon_code, source)
       VALUES (?, ?, ?, "pendiente", ?, ?, ?, ?, ?, "no", ?, ?, "public")'
    );
    $guestEmail = $guestEmail ?: null;
    $stmt->bind_param(
      'ssisssssss',
      $checkIn,
      $checkOut,
      $guests,
      $guestName,
      $guestLastName,
      $guestDni,
      $guestPhone,
      $guestEmail,
      $internalNotes,
      $validCouponCode
    );
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
      json_response(['ok' => false, 'message' => 'No se pudo guardar la solicitud.'], 400);
    }
    $reservationId = $mysqli->insert_id;
    $pricing = fetch_pricing($mysqli);
    $totals = calculate_pricing($pricing, $checkIn, $checkOut, $guests, $couponPercent);
    $paymentUrl = null;
    if ($paymentMethod !== 'hold') {
      $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
      $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
      $baseDir = rtrim(dirname($_SERVER['REQUEST_URI'] ?? ''), '/\\');
      $returnBaseUrl = $protocol . $host . $baseDir;
      $paymentUrl = create_mp_preference(
        $reservationId,
        $guestName,
        $guestLastName,
        $guestEmail ?: 'reservas@example.com',
        $totals['deposit'],
        $returnBaseUrl
      );
    }
    json_response([
      'ok' => true,
      'reservations' => fetch_reservations($mysqli),
      'coupons' => fetch_coupons($mysqli),
      'payment_url' => $paymentUrl,
      'payment_amount' => $totals['deposit'],
      'reservation_id' => $reservationId
    ]);
  }

  json_response(['ok' => false, 'message' => 'Acción no válida.'], 400);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Reserva - Cabaña</title>
  <style>
    :root {
      --bg: #f4f7fb;
      --card: #ffffff;
      --primary: #2563eb;
      --primary-dark: #1d4ed8;
      --text: #0f172a;
      --muted: #64748b;
      --border: #e2e8f0;
      --shadow: 0 22px 50px rgba(15, 23, 42, 0.12);
      --accent: #f59e0b;
      --success: #16a34a;
      --danger: #dc2626;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: "Inter", "Segoe UI", system-ui, sans-serif;
      background: var(--bg);
      color: var(--text);
    }
    header {
      padding: 54px 24px 120px;
      background: radial-gradient(circle at top, #60a5fa 0%, #2563eb 55%, #1e40af 100%);
      color: #fff;
    }
    header h1 {
      margin: 0 0 12px;
      font-size: 34px;
    }
    header p {
      margin: 0;
      opacity: 0.9;
      max-width: 560px;
    }
    main {
      max-width: 1120px;
      margin: -92px auto 64px;
      padding: 0 24px;
      display: grid;
      gap: 24px;
    }
    .grid-2 {
      display: grid;
      gap: 24px;
      grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));
    }
    .card {
      background: var(--card);
      border-radius: 20px;
      padding: 24px;
      box-shadow: var(--shadow);
      border: 1px solid var(--border);
    }
    .card h2 {
      margin-top: 0;
      font-size: 20px;
    }
    .badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: rgba(255, 255, 255, 0.2);
      color: #fff;
      padding: 6px 12px;
      border-radius: 999px;
      font-size: 12px;
    }
    .stepper {
      display: grid;
      gap: 12px;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      margin-bottom: 18px;
    }
    .step {
      padding: 12px 14px;
      border-radius: 12px;
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      font-weight: 600;
      font-size: 13px;
      color: #1e40af;
    }
    form {
      display: grid;
      gap: 18px;
    }
    label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      margin-bottom: 6px;
      color: var(--text);
    }
    input, select, textarea {
      width: 100%;
      padding: 12px 14px;
      border-radius: 12px;
      border: 1px solid var(--border);
      font-family: inherit;
      font-size: 14px;
      background: #f8fafc;
    }
    input:focus, textarea:focus {
      outline: none;
      border-color: #93c5fd;
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
      background: #fff;
    }
    textarea { min-height: 90px; }
    .form-grid {
      display: grid;
      gap: 16px;
    }
    .form-grid.two {
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    }
    .section-title {
      font-weight: 700;
      font-size: 15px;
      color: #1e293b;
    }
    .summary {
      background: linear-gradient(135deg, #eff6ff, #fff);
      border-radius: 16px;
      padding: 16px;
      display: grid;
      gap: 6px;
      border: 1px solid #bfdbfe;
    }
    .summary strong { font-size: 20px; }
    button {
      border: none;
      padding: 13px 20px;
      border-radius: 12px;
      font-weight: 600;
      cursor: pointer;
      background: var(--primary);
      color: #fff;
      transition: 0.2s ease;
    }
    button:hover { background: var(--primary-dark); }
    button.secondary {
      background: #e2e8f0;
      color: #1e293b;
    }
    button.secondary:hover {
      background: #cbd5f5;
    }
    .calendar {
      display: grid;
      grid-template-columns: repeat(7, 1fr);
      gap: 8px;
      margin-top: 16px;
    }
    .calendar .day-name {
      text-align: center;
      font-size: 12px;
      text-transform: uppercase;
      color: var(--muted);
    }
    .calendar .day {
      background: #f1f5f9;
      border-radius: 12px;
      padding: 10px;
      min-height: 70px;
      position: relative;
    }
    .calendar .day.reserved {
      background: #fee2e2;
    }
    .calendar .day span {
      font-size: 12px;
      font-weight: 600;
    }
    .info-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
    }
    .payments {
      display: grid;
      gap: 14px;
      background: #fef3c7;
      border-radius: 16px;
      padding: 18px;
      border: 1px solid #fde68a;
      color: #92400e;
    }
    .payments a {
      text-decoration: none;
      color: #b45309;
      font-weight: 600;
    }
    .availability {
      padding: 12px;
      border-radius: 14px;
      background: #dcfce7;
      color: #15803d;
      font-weight: 600;
    }
    .availability.unavailable {
      background: #fee2e2;
      color: #b91c1c;
    }
    .availability.pending {
      background: #f1f5f9;
      color: #475569;
    }
    .guest-step {
      padding: 14px;
      border-radius: 16px;
      border: 1px dashed #cbd5f5;
      background: #f8fafc;
      display: none;
    }
    .guest-step.visible {
      display: grid;
      gap: 16px;
    }
    .time-grid {
      display: grid;
      gap: 16px;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    }
    .time-card {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      padding: 14px;
      border-radius: 14px;
      display: grid;
      gap: 10px;
    }
    .time-header {
      display: flex;
      gap: 10px;
      align-items: center;
    }
    .time-icon {
      width: 36px;
      height: 36px;
      border-radius: 12px;
      background: #dbeafe;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
    }
    .time-hint {
      font-size: 12px;
      color: var(--muted);
    }
    .modal-overlay {
      position: fixed;
      inset: 0;
      background: rgba(15, 23, 42, 0.55);
      display: none;
      align-items: center;
      justify-content: center;
      padding: 24px;
      z-index: 50;
    }
    .modal-overlay.active {
      display: flex;
    }
    .modal {
      background: #fff;
      border-radius: 18px;
      padding: 24px;
      max-width: 480px;
      width: 100%;
      box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25);
      display: grid;
      gap: 16px;
    }
    .modal h3 {
      margin: 0;
    }
    .modal-actions {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
    }
    .modal-actions button {
      flex: 1;
    }
    .contact-card {
      display: grid;
      gap: 10px;
      background: #eff6ff;
      border-radius: 16px;
      padding: 16px;
      border: 1px solid #bfdbfe;
    }
    .contact-card a {
      color: #1d4ed8;
      font-weight: 600;
      text-decoration: none;
    }
    @media (max-width: 720px) {
      header { padding: 36px 16px 100px; }
      main { padding: 0 16px; }
    }
  </style>
</head>
<body>
  <header>
    <h1>Reservá tu estadía</h1>
    <p>Elegí fechas, revisá la disponibilidad y completá los datos para confirmar tu reserva o enviar una pre-reserva.</p>
  </header>

  <main>
    <section class="card">
      <div class="info-row">
        <div>
          <h2>Disponibilidad</h2>
          <span class="badge">Calendario actualizado</span>
        </div>
        <div>
          <button id="prevMonth" type="button">◀</button>
          <button id="nextMonth" type="button">▶</button>
        </div>
      </div>
      <strong id="monthLabel"></strong>
      <div class="calendar" id="calendar"></div>
    </section>

    <div class="grid-2">
      <section class="card">
        <h2>Solicitar reserva</h2>
        <div class="stepper">
          <div class="step">1. Fechas</div>
          <div class="step">2. Cantidad de huéspedes</div>
          <div class="step">3. Datos personales</div>
        </div>
        <form id="bookingForm">
          <div class="form-grid two">
            <div>
              <label for="checkIn">Check-in</label>
              <input type="date" id="checkIn" required />
            </div>
            <div>
              <label for="checkOut">Check-out</label>
              <input type="date" id="checkOut" required />
            </div>
          </div>
          <div class="availability pending" id="availabilityStatus">Seleccioná fechas para verificar disponibilidad.</div>
          <div id="guestStep" class="guest-step">
            <div class="section-title">¿Cuántos son?</div>
            <div class="form-grid two">
              <div>
                <label for="adults">Mayores de edad</label>
                <input type="number" id="adults" min="1" max="4" value="2" required />
              </div>
              <div>
                <label for="minors">Menores de edad</label>
                <input type="number" id="minors" min="0" max="4" value="0" required />
              </div>
              <div>
                <label for="coupon">Código de descuento</label>
                <input type="text" id="coupon" placeholder="Opcional" />
              </div>
            </div>
          </div>
          <div class="form-grid two">
            <div>
              <label for="firstName">Nombre</label>
              <input type="text" id="firstName" required />
            </div>
            <div>
              <label for="lastName">Apellido</label>
              <input type="text" id="lastName" required />
            </div>
          </div>
          <div class="form-grid two">
            <div>
              <label for="dni">DNI</label>
              <input type="text" id="dni" required />
            </div>
            <div>
              <label for="phone">Celular</label>
              <input type="text" id="phone" required />
            </div>
          </div>
          <div class="form-grid two">
            <div>
              <label for="email">Email (opcional)</label>
              <input type="email" id="email" />
            </div>
          </div>
          <div class="section-title">Horarios</div>
          <div class="time-grid">
            <div class="time-card">
              <div class="time-header">
                <span class="time-icon">🕓</span>
                <div>
                  <label for="arrival">Hora estimada de llegada</label>
                  <div class="time-hint">Orientativa</div>
                </div>
              </div>
              <input type="time" id="arrival" />
            </div>
            <div class="time-card">
              <div class="time-header">
                <span class="time-icon">🏡</span>
                <div>
                  <label for="checkInTime">Hora deseada de ingreso</label>
                  <div class="time-hint">Check-in</div>
                </div>
              </div>
              <input type="time" id="checkInTime" required />
            </div>
            <div class="time-card">
              <div class="time-header">
                <span class="time-icon">🚪</span>
                <div>
                  <label for="checkOutTime">Hora deseada de salida</label>
                  <div class="time-hint">Check-out</div>
                </div>
              </div>
              <input type="time" id="checkOutTime" required />
            </div>
          </div>
          <label for="notes">Comentarios</label>
          <textarea id="notes" placeholder="Preferencias, horarios especiales, etc."></textarea>
          <div class="summary">
            <span>Total estimado</span>
            <strong id="totalAmount">$0</strong>
            <span>Seña requerida</span>
            <strong id="depositAmount">$0</strong>
          </div>
          <button type="submit">Continuar</button>
        </form>
      </section>

      <section class="card">
        <h2>Pago y pre-reserva</h2>
        <div class="payments">
          <p>Podés pagar la seña online para confirmar tu estadía o enviar una pre-reserva y coordinar el pago con el dueño.</p>
          <p>La seña se calcula según el porcentaje configurado en el panel.</p>
        </div>
        <h2 style="margin-top: 24px;">Políticas y descuentos</h2>
        <div id="policyInfo" style="color: var(--muted);"></div>
        <h2 style="margin-top: 24px;">Contacto rápido</h2>
        <div class="contact-card">
          <div><strong>Ubicación</strong></div>
          <a href="https://maps.app.goo.gl/bC6DaDDZj2ko1ZrU7" target="_blank" rel="noopener">Ver en Google Maps</a>
          <div><strong>WhatsApp</strong></div>
          <a href="https://wa.me/5492494374144" target="_blank" rel="noopener">+54 9 249 437-4144</a>
        </div>
      </section>
    </div>
  </main>

  <div class="modal-overlay" id="messageModal">
    <div class="modal">
      <h3 id="messageTitle">Aviso</h3>
      <div id="messageBody"></div>
      <div class="modal-actions">
        <button id="messageClose" type="button">Entendido</button>
      </div>
    </div>
  </div>

  <div class="modal-overlay" id="paymentModal">
    <div class="modal">
      <h3>¿Cómo querés continuar?</h3>
      <div id="paymentSummary"></div>
      <div class="modal-actions">
        <button id="payNow" type="button">Pagar seña ahora</button>
        <button id="holdReservation" class="secondary" type="button">Enviar pre-reserva</button>
      </div>
    </div>
  </div>

  <script>
    const calendarEl = document.getElementById('calendar');
    const monthLabel = document.getElementById('monthLabel');
    const availabilityStatus = document.getElementById('availabilityStatus');
    const guestStep = document.getElementById('guestStep');

    const totalAmountEl = document.getElementById('totalAmount');
    const depositAmountEl = document.getElementById('depositAmount');
    const policyInfo = document.getElementById('policyInfo');

    const messageModal = document.getElementById('messageModal');
    const messageTitle = document.getElementById('messageTitle');
    const messageBody = document.getElementById('messageBody');
    const messageClose = document.getElementById('messageClose');

    const paymentModal = document.getElementById('paymentModal');
    const paymentSummary = document.getElementById('paymentSummary');
    const payNow = document.getElementById('payNow');
    const holdReservation = document.getElementById('holdReservation');

    let currentDate = new Date();
    let state = {
      pricing: {
        pricePerPerson: null,
        minNights: 1,
        depositPercent: null,
        extraGuest: 0,
        weeklyDiscount: null,
        monthlyDiscount: null,
        notes: ''
      },
      coupons: [],
      reservations: []
    };

    const formatCurrency = (value) =>
      new Intl.NumberFormat('es-AR', { style: 'currency', currency: 'ARS', maximumFractionDigits: 0 }).format(value || 0);

    const apiGet = async (action) => {
      const response = await fetch(`reserva.php?action=${action}`, { headers: { 'Accept': 'application/json' } });
      const data = await response.json();
      if (!response.ok || !data.ok) {
        throw new Error(data.message || 'No se pudo cargar la información.');
      }
      return data;
    };

    const apiPost = async (action, payload) => {
      const response = await fetch(`reserva.php?action=${action}` , {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await response.json();
      if (!response.ok || !data.ok) {
        throw new Error(data.message || 'No se pudo guardar la información.');
      }
      return data;
    };

    const showMessage = ({ title, message }) => {
      messageTitle.textContent = title;
      messageBody.innerHTML = message;
      messageModal.classList.add('active');
    };

    const closeMessage = () => {
      messageModal.classList.remove('active');
    };

    const askPaymentChoice = (summaryHtml) => new Promise((resolve) => {
      paymentSummary.innerHTML = summaryHtml;
      paymentModal.classList.add('active');
      const cleanup = () => {
        paymentModal.classList.remove('active');
        payNow.removeEventListener('click', onPay);
        holdReservation.removeEventListener('click', onHold);
      };
      const onPay = () => {
        cleanup();
        resolve('pay');
      };
      const onHold = () => {
        cleanup();
        resolve('hold');
      };
      payNow.addEventListener('click', onPay);
      holdReservation.addEventListener('click', onHold);
    });

    messageClose.addEventListener('click', closeMessage);

    const syncState = (data) => {
      if (data.pricing) {
        state.pricing = {
          pricePerPerson: data.pricing.price_per_person ?? data.pricing.pricePerPerson ?? state.pricing.pricePerPerson,
          minNights: data.pricing.min_nights ?? data.pricing.minNights ?? state.pricing.minNights,
          depositPercent: data.pricing.deposit_percent ?? data.pricing.depositPercent ?? state.pricing.depositPercent,
          extraGuest: data.pricing.extra_guest ?? data.pricing.extraGuest ?? state.pricing.extraGuest,
          weeklyDiscount: data.pricing.weekly_discount ?? data.pricing.weeklyDiscount ?? state.pricing.weeklyDiscount,
          monthlyDiscount: data.pricing.monthly_discount ?? data.pricing.monthlyDiscount ?? state.pricing.monthlyDiscount,
          notes: data.pricing.notes ?? state.pricing.notes
        };
      }
      if (data.coupons) {
        state.coupons = data.coupons;
      }
      if (data.reservations) {
        state.reservations = data.reservations;
      }
    };

    const getPricing = () => state.pricing;

    const getReservations = () => state.reservations;

    const calculateNights = (start, end) => {
      const diff = new Date(end) - new Date(start);
      return Math.max(Math.ceil(diff / (1000 * 60 * 60 * 24)), 0);
    };

    const calculatePricing = (start, end, guests, coupon) => {
      const pricing = getPricing();
      const nights = calculateNights(start, end);
      const base = nights * guests * Number(pricing.pricePerPerson || 0);
      const discount = nights >= 30
        ? pricing.monthlyDiscount
        : nights >= 7
          ? pricing.weeklyDiscount
          : 0;
      let total = base * (1 - (discount || 0) / 100);
      const today = new Date().toISOString().split('T')[0];
      const couponMatch = state.coupons.find((c) =>
        c.code === (coupon || '').toUpperCase() &&
        (!c.expires || c.expires >= today) &&
        (c.limit === 0 || c.uses < c.limit)
      );
      if (couponMatch) {
        total *= 1 - (couponMatch.percent || 0) / 100;
      }
      const deposit = total * (pricing.depositPercent || 0) / 100;
      return { total, deposit, nights, couponMatch };
    };

    const isAvailable = (start, end) => {
      const reservations = getReservations();
      return !reservations.some((res) => !(end <= res.checkIn || start >= res.checkOut));
    };

    const renderCalendar = () => {
      calendarEl.innerHTML = '';
      const reservations = getReservations();
      const year = currentDate.getFullYear();
      const month = currentDate.getMonth();
      const firstDay = new Date(year, month, 1);
      const startDay = firstDay.getDay() === 0 ? 6 : firstDay.getDay() - 1;
      const daysInMonth = new Date(year, month + 1, 0).getDate();

      const dayNames = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
      dayNames.forEach((name) => {
        const day = document.createElement('div');
        day.textContent = name;
        day.className = 'day-name';
        calendarEl.appendChild(day);
      });

      for (let i = 0; i < startDay; i++) {
        const empty = document.createElement('div');
        empty.className = 'day';
        calendarEl.appendChild(empty);
      }

      for (let d = 1; d <= daysInMonth; d++) {
        const date = new Date(year, month, d);
        const dateStr = date.toISOString().split('T')[0];
        const isReserved = reservations.some((r) => dateStr >= r.checkIn && dateStr < r.checkOut);
        const day = document.createElement('div');
        day.className = `day ${isReserved ? 'reserved' : ''}`;
        day.innerHTML = `<span>${d}</span>`;
        calendarEl.appendChild(day);
      }

      monthLabel.textContent = currentDate.toLocaleDateString('es-AR', { month: 'long', year: 'numeric' });
    };

    const updatePolicy = () => {
      const pricing = getPricing();
      policyInfo.innerHTML = `
        <p>Precio base por persona: <strong>${formatCurrency(pricing.pricePerPerson)}</strong></p>
        <p>Mínimo de noches: <strong>${pricing.minNights}</strong></p>
        <p>Seña requerida: <strong>${pricing.depositPercent}%</strong></p>
        <p>Descuento semanal: <strong>${pricing.weeklyDiscount}%</strong> · Descuento mensual: <strong>${pricing.monthlyDiscount}%</strong></p>
        <p>${pricing.notes ? pricing.notes : 'Podés consultar políticas adicionales por WhatsApp.'}</p>
      `;
    };

    const getGuestTotals = () => {
      const adults = Number(document.getElementById('adults').value || 0);
      const minors = Number(document.getElementById('minors').value || 0);
      return { adults, minors, total: adults + minors };
    };

    const updateAvailability = () => {
      const checkIn = document.getElementById('checkIn').value;
      const checkOut = document.getElementById('checkOut').value;
      const guests = getGuestTotals();
      const coupon = document.getElementById('coupon').value.trim();
      if (!checkIn || !checkOut) {
        availabilityStatus.textContent = 'Seleccioná fechas para verificar disponibilidad.';
        availabilityStatus.classList.remove('unavailable');
        availabilityStatus.classList.add('pending');
        guestStep.classList.remove('visible');
        totalAmountEl.textContent = formatCurrency(0);
        depositAmountEl.textContent = formatCurrency(0);
        return;
      }
      const available = isAvailable(checkIn, checkOut);
      availabilityStatus.textContent = available ? '¡Fechas disponibles! Ahora indicá cuántos son.' : 'No hay disponibilidad para esas fechas.';
      availabilityStatus.classList.toggle('unavailable', !available);
      availabilityStatus.classList.toggle('pending', false);
      guestStep.classList.toggle('visible', available);
      if (!available) {
        totalAmountEl.textContent = formatCurrency(0);
        depositAmountEl.textContent = formatCurrency(0);
        return;
      }
      if (guests.total > 4) {
        availabilityStatus.textContent = 'El máximo permitido es 4 personas en total.';
        availabilityStatus.classList.add('unavailable');
        totalAmountEl.textContent = formatCurrency(0);
        depositAmountEl.textContent = formatCurrency(0);
        return;
      }
      const pricing = calculatePricing(checkIn, checkOut, guests.total, coupon);
      totalAmountEl.textContent = formatCurrency(pricing.total);
      depositAmountEl.textContent = formatCurrency(pricing.deposit);
    };

    document.getElementById('prevMonth').addEventListener('click', () => {
      currentDate.setMonth(currentDate.getMonth() - 1);
      renderCalendar();
    });

    document.getElementById('nextMonth').addEventListener('click', () => {
      currentDate.setMonth(currentDate.getMonth() + 1);
      renderCalendar();
    });

    ['checkIn', 'checkOut', 'adults', 'minors', 'coupon'].forEach((id) => {
      document.getElementById(id).addEventListener('input', updateAvailability);
    });

    document.getElementById('bookingForm').addEventListener('submit', async (event) => {
      event.preventDefault();
      const checkIn = document.getElementById('checkIn').value;
      const checkOut = document.getElementById('checkOut').value;
      if (!isAvailable(checkIn, checkOut)) {
        showMessage({
          title: 'Sin disponibilidad',
          message: 'Las fechas seleccionadas no están disponibles. Probá otras fechas.'
        });
        return;
      }
      const guests = getGuestTotals();
      if (guests.total < 1 || guests.total > 4) {
        showMessage({
          title: 'Cantidad inválida',
          message: 'La reserva admite hasta 4 personas en total.'
        });
        return;
      }
      const summaryHtml = `
        <p><strong>Fecha:</strong> ${checkIn} al ${checkOut}</p>
        <p><strong>Huéspedes:</strong> ${guests.total}</p>
        <p><strong>Total estimado:</strong> ${totalAmountEl.textContent}</p>
        <p><strong>Seña:</strong> ${depositAmountEl.textContent}</p>
      `;
      const choice = await askPaymentChoice(summaryHtml);
      const payload = {
        check_in: checkIn,
        check_out: checkOut,
        guests: guests.total,
        adults: guests.adults,
        minors: guests.minors,
        coupon_code: document.getElementById('coupon').value.trim(),
        guest_name: document.getElementById('firstName').value.trim(),
        guest_last_name: document.getElementById('lastName').value.trim(),
        guest_dni: document.getElementById('dni').value.trim(),
        guest_phone: document.getElementById('phone').value.trim(),
        guest_email: document.getElementById('email').value.trim(),
        arrival: document.getElementById('arrival').value,
        check_in_time: document.getElementById('checkInTime').value,
        check_out_time: document.getElementById('checkOutTime').value,
        notes: document.getElementById('notes').value.trim(),
        payment_method: choice
      };
      try {
        const data = await apiPost('add_public_reservation', payload);
        syncState(data);
        if (choice === 'pay' && data.payment_url) {
          window.location.href = data.payment_url;
          return;
        }
        showMessage({
          title: 'Pre-reserva enviada',
          message: `
            <p>¡Listo! Recibimos tu pre-reserva. Te contactaremos para coordinar el pago.</p>
            <p>Si querés acelerar el proceso, escribinos por WhatsApp:</p>
            <p><a href="https://wa.me/5492494374144" target="_blank" rel="noopener">+54 9 249 437-4144</a></p>
          `
        });
        event.target.reset();
        renderCalendar();
        updatePolicy();
        updateAvailability();
      } catch (error) {
        showMessage({
          title: 'Ups, algo salió mal',
          message: error.message
        });
      }
    });

    const bootstrap = async () => {
      try {
        const data = await apiGet('bootstrap');
        syncState(data);
        renderCalendar();
        updatePolicy();
        updateAvailability();
      } catch (error) {
        showMessage({
          title: 'Error de carga',
          message: error.message
        });
      }
    };

    bootstrap();
  </script>
</body>
</html>