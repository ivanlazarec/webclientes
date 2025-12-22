<?php
$dbConfig = [
  'host' => '127.0.0.1',
  'name' => 'u460517132_39vtc',
  'user' => 'u460517132_o6iFe',
  'pass' => '1NNNYipmXc',
  'charset' => 'utf8'
];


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
      source VARCHAR(20) NOT NULL DEFAULT 'owner',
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
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
  header('Pragma: no-cache');
  header('Expires: 0');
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

  if ($action === 'save_pricing') {
    $pricePerPerson = $input['price_per_person'] ?? 0;
    $minNights = $input['min_nights'] ?? 1;
    $depositPercent = $input['deposit_percent'] ?? 0;
    $extraGuest = $input['extra_guest'] ?? 0;
    $weeklyDiscount = $input['weekly_discount'] ?? 0;
    $monthlyDiscount = $input['monthly_discount'] ?? 0;
    $notes = $input['notes'] ?? '';
    $stmt = $mysqli->prepare(
      'INSERT INTO cabana_pricing (id, price_per_person, min_nights, deposit_percent, extra_guest, weekly_discount, monthly_discount, notes)
       VALUES (1, ?, ?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE price_per_person = VALUES(price_per_person), min_nights = VALUES(min_nights), deposit_percent = VALUES(deposit_percent),
       extra_guest = VALUES(extra_guest), weekly_discount = VALUES(weekly_discount), monthly_discount = VALUES(monthly_discount), notes = VALUES(notes)'
    );
    $stmt->bind_param(
      'diidiis',
      $pricePerPerson,
      $minNights,
      $depositPercent,
      $extraGuest,
      $weeklyDiscount,
      $monthlyDiscount,
      $notes
    );
    $stmt->execute();
    $stmt->close();
    json_response(['ok' => true, 'pricing' => fetch_pricing($mysqli)]);
  }

  if ($action === 'add_coupon') {
    $code = strtoupper(trim($input['code'] ?? ''));
    $percent = $input['percent'] ?? 0;
    $limit = $input['limit'] ?? 0;
    $expires = $input['expires'] ?? '';
    $stmt = $mysqli->prepare(
      'INSERT INTO cabana_coupons (code, percent, usage_limit, uses, expires) VALUES (?, ?, ?, 0, ?)'
    );
    $expires = $expires ?: null;
    $stmt->bind_param('siis', $code, $percent, $limit, $expires);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
      json_response(['ok' => false, 'message' => 'No se pudo guardar el cupón.'], 400);
    }
    json_response(['ok' => true, 'coupons' => fetch_coupons($mysqli)]);
  }

  if ($action === 'delete_coupon') {
    $stmt = $mysqli->prepare('DELETE FROM cabana_coupons WHERE id = ?');
    $couponId = (int) ($input['id'] ?? 0);
    $stmt->bind_param('i', $couponId);
    $stmt->execute();
    $stmt->close();
    json_response(['ok' => true, 'coupons' => fetch_coupons($mysqli)]);
  }

  if ($action === 'add_reservation') {
    $checkIn = $input['check_in'] ?? '';
    $checkOut = $input['check_out'] ?? '';
    $guests = $input['guests'] ?? 0;
    $status = $input['status'] ?? 'pendiente';
    $guestName = $input['guest_name'] ?? '';
    $guestLastName = $input['guest_last_name'] ?? '';
    $guestDni = $input['guest_dni'] ?? '';
    $guestPhone = $input['guest_phone'] ?? '';
    $guestEmail = $input['guest_email'] ?? '';
    $depositPaid = $input['deposit_paid'] ?? 'no';
    $internalNotes = $input['internal_notes'] ?? '';
    $couponCode = $input['coupon_code'] ?? '';
    $stmt = $mysqli->prepare(
      'INSERT INTO cabana_reservations (check_in, check_out, guests, status, guest_name, guest_last_name, guest_dni, guest_phone, guest_email, deposit_paid, internal_notes, coupon_code, source)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "owner")'
    );
    $guestEmail = $guestEmail ?: null;
    $couponCode = $couponCode ?: null;
    $stmt->bind_param(
      'ssisssssssss',
      $checkIn,
      $checkOut,
      $guests,
      $status,
      $guestName,
      $guestLastName,
      $guestDni,
      $guestPhone,
      $guestEmail,
      $depositPaid,
      $internalNotes,
      $couponCode
    );
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
      json_response(['ok' => false, 'message' => 'No se pudo guardar la reserva.'], 400);
    }
    json_response(['ok' => true, 'reservations' => fetch_reservations($mysqli)]);
  }
if ($action === 'update_reservation') {
    $reservationId = (int) ($input['id'] ?? 0);
    $checkIn = $input['check_in'] ?? '';
    $checkOut = $input['check_out'] ?? '';
    $guests = $input['guests'] ?? 0;
    $status = $input['status'] ?? 'pendiente';
    $guestName = $input['guest_name'] ?? '';
    $guestLastName = $input['guest_last_name'] ?? '';
    $guestDni = $input['guest_dni'] ?? '';
    $guestPhone = $input['guest_phone'] ?? '';
    $guestEmail = $input['guest_email'] ?? '';
    $depositPaid = $input['deposit_paid'] ?? 'no';
    $internalNotes = $input['internal_notes'] ?? '';
    $couponCode = $input['coupon_code'] ?? '';
    $stmt = $mysqli->prepare(
      'UPDATE cabana_reservations
       SET check_in = ?, check_out = ?, guests = ?, status = ?, guest_name = ?, guest_last_name = ?, guest_dni = ?, guest_phone = ?, guest_email = ?, deposit_paid = ?, internal_notes = ?, coupon_code = ?
       WHERE id = ?'
    );
    $guestEmail = $guestEmail ?: null;
    $couponCode = $couponCode ?: null;
    $stmt->bind_param(
      'ssisssssssssi',
      $checkIn,
      $checkOut,
      $guests,
      $status,
      $guestName,
      $guestLastName,
      $guestDni,
      $guestPhone,
      $guestEmail,
      $depositPaid,
      $internalNotes,
      $couponCode,
      $reservationId
    );
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
      json_response(['ok' => false, 'message' => 'No se pudo actualizar la reserva.'], 400);
    }
    json_response(['ok' => true, 'reservations' => fetch_reservations($mysqli)]);
  }
  if ($action === 'delete_reservation') {
    $stmt = $mysqli->prepare('DELETE FROM cabana_reservations WHERE id = ?');
    $reservationId = (int) ($input['id'] ?? 0);
    $stmt->bind_param('i', $reservationId);
    $stmt->execute();
    $stmt->close();
    json_response(['ok' => true, 'reservations' => fetch_reservations($mysqli)]);
  }

  json_response(['ok' => false, 'message' => 'Acción no válida.'], 400);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate, max-age=0" />
  <meta http-equiv="Pragma" content="no-cache" />
  <meta http-equiv="Expires" content="0" />
  <title>Panel de Dueño - Gestión de Reservas</title>
  <style>
    :root {
      --bg: #f3f6fb;
      --card: #ffffff;
      --primary: #2563eb;
      --primary-dark: #1e40af;
      --text: #111827;
      --muted: #6b7280;
      --success: #10b981;
      --warning: #f59e0b;
      --danger: #ef4444;
      --border: #e5e7eb;
      --shadow: 0 16px 30px rgba(15, 23, 42, 0.08);
      --glass: rgba(255, 255, 255, 0.7);
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: "Inter", "Segoe UI", system-ui, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
    }
    header {
      background: linear-gradient(120deg, #111827, #1d4ed8);
      color: #fff;
      padding: 36px 24px 80px;
    }
    header h1 {
      margin: 0 0 8px;
      font-size: 30px;
    }
    header p {
      margin: 0;
      opacity: 0.9;
    }
    main {
      max-width: 1200px;
      margin: -48px auto 48px;
      padding: 0 24px;
    }
    .grid {
      display: grid;
      gap: 24px;
    }
    .grid-2 {
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    }
    .grid-3 {
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    }
    .card {
      background: var(--card);
      border-radius: 16px;
      padding: 24px;
      box-shadow: var(--shadow);
      border: 1px solid var(--border);
      position: relative;
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .card:hover {
      transform: translateY(-2px);
      box-shadow: 0 18px 40px rgba(15, 23, 42, 0.12);
    }
    .card h2 {
      margin-top: 0;
      font-size: 20px;
    }
    .card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      margin-bottom: 16px;
    }
    .card-header p {
      margin: 6px 0 0;
      color: var(--muted);
      font-size: 13px;
    }
    .drag-handle {
      cursor: grab;
      padding: 6px 10px;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: #f8fafc;
      color: var(--muted);
      font-size: 12px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .pill {
      background: #eef2ff;
      color: #3730a3;
      padding: 6px 12px;
      border-radius: 999px;
      font-size: 12px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .controls {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
    }
    button, .button {
      border: none;
      padding: 12px 18px;
      border-radius: 10px;
      font-weight: 600;
      cursor: pointer;
      background: var(--primary);
      color: #fff;
      transition: 0.2s ease;
    }
    button:hover, .button:hover {
      background: var(--primary-dark);
    }
    button.secondary {
      background: #e0e7ff;
      color: #1e1b4b;
    }
    button.ghost {
      background: transparent;
      border: 1px solid var(--border);
      color: var(--text);
    }
    .calendar {
      display: grid;
      grid-template-columns: repeat(7, 1fr);
      gap: 8px;
      margin-top: 16px;
    }
    .calendar .day-name {
      font-weight: 600;
      font-size: 12px;
      text-transform: uppercase;
      color: var(--muted);
      text-align: center;
    }
    .calendar .day {
      background: #f8fafc;
      border-radius: 10px;
      padding: 10px;
      min-height: 76px;
      border: 1px solid transparent;
      position: relative;
      overflow: hidden;
    }
    .calendar .day.disabled {
      opacity: 0.4;
    }
    .calendar .day span {
      font-size: 12px;
      font-weight: 600;
    }
    .badge {
      font-size: 10px;
      padding: 4px 6px;
      border-radius: 8px;
      display: inline-block;
      margin-top: 6px;
      background: #ffe4e6;
      color: #9f1239;
    }
    .badge.available {
      background: #dcfce7;
      color: #166534;
    }
    .reservation-list {
      display: grid;
      gap: 12px;
    }
    .reservation-item {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 12px;
      padding: 12px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: #f8fafc;
    }
    .reservation-item h4 {
      margin: 0 0 4px;
    }
    .reservation-item p {
      margin: 0;
      color: var(--muted);
      font-size: 13px;
    }
    .form-grid {
      display: grid;
      gap: 16px;
    }
    .form-grid.two {
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    }
    label {
      font-size: 13px;
      font-weight: 600;
      margin-bottom: 6px;
      display: block;
    }
    input, select, textarea {
      width: 100%;
      padding: 10px 12px;
      border-radius: 10px;
      border: 1px solid var(--border);
      font-family: inherit;
      font-size: 14px;
      background: #fff;
    }
    textarea { min-height: 90px; resize: vertical; }
    .modal {
      position: fixed;
      inset: 0;
      background: rgba(15, 23, 42, 0.6);
      display: none;
      align-items: center;
      justify-content: center;
      padding: 24px;
      z-index: 20;
    }
    .modal.active { display: flex; }
    .modal-content {
      background: #fff;
      border-radius: 16px;
      padding: 24px;
      max-width: 640px;
      width: 100%;
      box-shadow: var(--shadow);
    }
    .summary {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 12px;
      border-radius: 12px;
      background: #eef2ff;
      margin-top: 12px;
    }
    .summary strong { font-size: 18px; }
    .tag {
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 11px;
      background: #fef9c3;
      color: #a16207;
    }
    .flex-between {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
    }
    .section-grid {
      display: grid;
      gap: 24px;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      grid-auto-rows: minmax(120px, auto);
    }
    .panel-grid {
      display: grid;
      gap: 24px;
    }
    .panel-grid .card {
      backdrop-filter: blur(8px);
    }
    .section-grid .card {
      cursor: default;
    }
    .section-grid .card.dragging {
      opacity: 0.6;
      transform: scale(0.98);
    }
    .layout-hint {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 12px;
      color: #c7d2fe;
      margin-top: 10px;
    }
    @media (max-width: 720px) {
      header { padding: 24px 16px; }
      main { padding: 0 16px; }
      .controls {
        width: 100%;
      }
      .controls button {
        flex: 1;
      }
      .summary {
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
      }
      .modal-content {
        padding: 20px;
      }
      .section-grid {
        grid-template-columns: 1fr;
      }
    }
    @media (max-width: 520px) {
      header h1 {
        font-size: 24px;
      }
      .card {
        padding: 18px;
      }
      .calendar .day {
        min-height: 58px;
        padding: 8px;
      }
    }
  </style>
</head>
<body>
  <header>
    <h1>Panel de Dueño</h1>
    <p>Gestión completa de reservas, precios y promociones de tu cabaña.</p>
    <div class="layout-hint">🧲 Reordená los paneles arrastrando las tarjetas.</div>
  </header>
  <main class="panel-grid">
    <section class="card">
      <div class="card-header">
        <div>
          <h2>Calendario de reservas</h2>
          <span class="pill">Vista mensual · Actualizada al instante</span>
        </div>
        <div class="controls">
          <button id="prevMonth" class="secondary">◀</button>
          <button id="nextMonth" class="secondary">▶</button>
          <button id="openModal">Nueva reserva</button>
        </div>
      </div>
      <div class="flex-between" style="margin-top: 16px;">
        <strong id="monthLabel"></strong>
        <span class="tag" id="occupancyTag"></span>
      </div>
      <div class="calendar" id="calendar"></div>
    </section>

    <section class="section-grid" id="dashboardGrid">
      <section class="card" draggable="true" data-panel="recent">
        <div class="card-header">
          <div>
            <h2>Reservas recientes</h2>
            <p>Accesos rápidos a las próximas reservas.</p>
          </div>
          <span class="drag-handle">⠿ Mover</span>
        </div>
        <div class="reservation-list" id="reservationList"></div>
      </section>
<section class="card" draggable="true" data-panel="pending">
        <div class="card-header">
          <div>
            <h2>Pendientes de pago</h2>
            <p>Reservas sin seña para contactar o actualizar el cobro.</p>
          </div>
          <span class="drag-handle">⠿ Mover</span>
        </div>
        <div class="reservation-list" id="pendingReservationList"></div>
      </section>
      <section class="card" draggable="true" data-panel="pricing">
        <div class="card-header">
          <div>
            <h2>Configuración de precios</h2>
            <p>Definí tarifas, mínimos y seña.</p>
          </div>
          <span class="drag-handle">⠿ Mover</span>
        </div>
        <form id="pricingForm" class="form-grid">
          <div class="form-grid two">
            <div>
              <label for="pricePerPerson">Precio por persona / noche</label>
              <input type="number" id="pricePerPerson" min="0" step="0.01" placeholder="Ej: 15000" required />
            </div>
            <div>
              <label for="minNights">Mínimo de noches</label>
              <input type="number" id="minNights" min="1" value="1" />
            </div>
          </div>
          <div class="form-grid two">
            <div>
              <label for="depositPercent">Seña (% del total)</label>
              <input type="number" id="depositPercent" min="0" max="100" value="30" />
            </div>
            <div>
              <label for="extraGuest">Recargo por huésped extra</label>
              <input type="number" id="extraGuest" min="0" step="0.01" placeholder="Ej: 2000" />
            </div>
          </div>
          <div class="form-grid two">
            <div>
              <label for="weeklyDiscount">Descuento semanal (%)</label>
              <input type="number" id="weeklyDiscount" min="0" max="100" value="10" />
            </div>
            <div>
              <label for="monthlyDiscount">Descuento mensual (%)</label>
              <input type="number" id="monthlyDiscount" min="0" max="100" value="20" />
            </div>
          </div>
          <label for="notes">Notas internas</label>
          <textarea id="notes" placeholder="Notas sobre política de pagos, reglas de la cabaña, etc."></textarea>
          <button type="submit">Guardar configuración</button>
        </form>
      </section>

      <section class="card" draggable="true" data-panel="coupons">
        <div class="card-header">
          <div>
            <h2>Códigos de descuento</h2>
            <p>Creá promociones y campañas especiales.</p>
          </div>
          <span class="drag-handle">⠿ Mover</span>
        </div>
        <form id="couponForm" class="form-grid two">
          <div>
            <label for="couponCode">Código</label>
            <input type="text" id="couponCode" placeholder="EJ: INVIERNO10" required />
          </div>
          <div>
            <label for="couponPercent">Descuento (%)</label>
            <input type="number" id="couponPercent" min="0" max="100" required />
          </div>
          <div>
            <label for="couponLimit">Usos máximos</label>
            <input type="number" id="couponLimit" min="1" value="50" />
          </div>
          <div>
            <label for="couponExpires">Válido hasta</label>
            <input type="date" id="couponExpires" />
          </div>
          <button type="submit">Agregar código</button>
        </form>
        <div class="reservation-list" id="couponList" style="margin-top: 16px;"></div>
      </section>
    </section>
  </main>

  <div class="modal" id="reservationModal">
    <div class="modal-content">
      <div class="flex-between">
        <h2 id="reservationModalTitle">Nueva reserva</h2>
        <button class="ghost" id="closeModal">Cerrar</button>
      </div>
      <form id="reservationForm" class="form-grid">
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
        <div class="form-grid two">
          <div>
            <label for="guests">Cantidad de personas</label>
            <input type="number" id="guests" min="1" value="2" required />
          </div>
          <div>
            <label for="status">Estado</label>
            <select id="status">
              <option value="confirmada">Confirmada</option>
              <option value="pendiente">Pendiente</option>
              <option value="bloqueada">Bloqueada</option>
            </select>
          </div>
        </div>
        <div class="form-grid two">
          <div>
            <label for="guestName">Nombre</label>
            <input type="text" id="guestName" required />
          </div>
          <div>
            <label for="guestLastName">Apellido</label>
            <input type="text" id="guestLastName" required />
          </div>
        </div>
        <div class="form-grid two">
          <div>
            <label for="guestDni">DNI</label>
            <input type="text" id="guestDni" required />
          </div>
          <div>
            <label for="guestPhone">Celular</label>
            <input type="text" id="guestPhone" required />
          </div>
        </div>
        <div class="form-grid two">
          <div>
            <label for="guestEmail">Email (opcional)</label>
            <input type="email" id="guestEmail" placeholder="persona@email.com" />
          </div>
          <div>
            <label for="depositPaid">Seña recibida</label>
            <select id="depositPaid">
              <option value="no">No</option>
              <option value="si">Sí</option>
            </select>
          </div>
        </div>
        <label for="internalNotes">Notas internas</label>
        <textarea id="internalNotes" placeholder="Preferencias del huésped, horarios, etc."></textarea>
        <div class="summary">
          <div>
            <strong id="totalAmount">$0</strong>
            <p style="margin: 4px 0 0; font-size: 12px; color: var(--muted);">Total estimado</p>
          </div>
          <div>
            <strong id="depositAmount">$0</strong>
            <p style="margin: 4px 0 0; font-size: 12px; color: var(--muted);">Seña sugerida</p>
          </div>
        </div>
        <button type="submit" id="reservationSubmit">Guardar reserva</button>
      </form>
    </div>
  </div>

  <script>
    const calendarEl = document.getElementById('calendar');
    const monthLabel = document.getElementById('monthLabel');
    const reservationList = document.getElementById('reservationList');
    const pendingReservationList = document.getElementById('pendingReservationList');
    const occupancyTag = document.getElementById('occupancyTag');

    const pricingForm = document.getElementById('pricingForm');
    const couponForm = document.getElementById('couponForm');
    const couponList = document.getElementById('couponList');

    const modal = document.getElementById('reservationModal');
    const openModalBtn = document.getElementById('openModal');
    const closeModalBtn = document.getElementById('closeModal');
    const reservationForm = document.getElementById('reservationForm');
    const reservationModalTitle = document.getElementById('reservationModalTitle');
    const reservationSubmit = document.getElementById('reservationSubmit');

    const totalAmountEl = document.getElementById('totalAmount');
    const depositAmountEl = document.getElementById('depositAmount');

    let editingReservationId = null;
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
      
      const parseJsonResponse = async (response) => {
      const text = await response.text();
      if (!text.trim()) {
        throw new Error('Respuesta vacía del servidor.');
      }
      try {
        return JSON.parse(text);
      } catch (error) {
        throw new Error(`Respuesta inválida del servidor: ${text.slice(0, 200)}`);
      }
    };


    const apiGet = async (action) => {
      const response = await fetch(`panel.php?action=${action}`, {
        headers: { 'Accept': 'application/json' },
        cache: 'no-store'
      });
      const data = await parseJsonResponse(response);
      if (!response.ok || !data.ok) {
        throw new Error(data.message || 'No se pudo cargar la información.');
      }
      return data;
    };

    const apiPost = async (action, payload) => {
      const response = await fetch(`panel.php?action=${action}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        cache: 'no-store',
        body: JSON.stringify(payload)
      });
      const data = await parseJsonResponse(response);
      if (!response.ok || !data.ok) {
        throw new Error(data.message || 'No se pudo guardar la información.');
      }
      return data;
    };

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

    const calculatePricing = (start, end, guests) => {
      const pricing = getPricing();
      const nights = calculateNights(start, end);
      const base = nights * guests * Number(pricing.pricePerPerson || 0);
      const discount = nights >= 30
        ? pricing.monthlyDiscount
        : nights >= 7
          ? pricing.weeklyDiscount
          : 0;
      const discountedTotal = base * (1 - (discount || 0) / 100);
      const deposit = discountedTotal * (pricing.depositPercent || 0) / 100;
      return { total: discountedTotal, deposit, nights };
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
        empty.className = 'day disabled';
        calendarEl.appendChild(empty);
      }

      let reservedDays = 0;
      for (let d = 1; d <= daysInMonth; d++) {
        const date = new Date(year, month, d);
        const dateStr = date.toISOString().split('T')[0];
        const dayReservations = reservations.filter((r) => dateStr >= r.checkIn && dateStr < r.checkOut);
        const isReserved = dayReservations.length > 0;
        if (isReserved) reservedDays++;

        const day = document.createElement('div');
        day.className = 'day';
        day.innerHTML = `<span>${d}</span>`;
        const badge = document.createElement('div');
        badge.className = `badge ${isReserved ? '' : 'available'}`;
        badge.textContent = isReserved ? `${dayReservations.length} reserva${dayReservations.length > 1 ? 's' : ''}` : 'Disponible';
        day.appendChild(badge);
        calendarEl.appendChild(day);
      }

      const occupancy = daysInMonth ? Math.round((reservedDays / daysInMonth) * 100) : 0;
      occupancyTag.textContent = `${occupancy}% ocupación`;
      monthLabel.textContent = currentDate.toLocaleDateString('es-AR', { month: 'long', year: 'numeric' });
    };

    const renderReservations = () => {
      const reservations = getReservations()
        .sort((a, b) => new Date(a.checkIn) - new Date(b.checkIn))
        .slice(0, 8);
      reservationList.innerHTML = '';
      if (!reservations.length) {
        reservationList.innerHTML = '<p style="color: var(--muted);">Aún no hay reservas registradas.</p>';
        return;
      }
      reservations.forEach((res) => {
        const item = document.createElement('div');
        item.className = 'reservation-item';
        item.innerHTML = `
          <div>
            <h4>${res.guestName} ${res.guestLastName}</h4>
            <p>${res.checkIn} → ${res.checkOut} · ${res.guests} personas</p>
            <p>Estado: ${res.status} · DNI: ${res.guestDni}</p>
          </div>
          <button class="ghost" data-id="${res.id}">Eliminar</button>
        `;
        item.querySelector('button').addEventListener('click', () => deleteReservation(res.id));
        reservationList.appendChild(item);
      });
    };
const renderPendingReservations = () => {
      const pendingReservations = getReservations()
        .filter((res) => res.depositPaid === 'no')
        .sort((a, b) => new Date(a.checkIn) - new Date(b.checkIn));
      pendingReservationList.innerHTML = '';
      if (!pendingReservations.length) {
        pendingReservationList.innerHTML = '<p style="color: var(--muted);">No hay reservas pendientes de pago.</p>';
        return;
      }
      pendingReservations.forEach((res) => {
        const item = document.createElement('div');
        item.className = 'reservation-item';
        const emailLabel = res.guestEmail ? res.guestEmail : 'Sin email';
        item.innerHTML = `
          <div>
            <h4>${res.guestName} ${res.guestLastName}</h4>
            <p>${res.checkIn} → ${res.checkOut} · ${res.guests} personas</p>
            <p>Estado: ${res.status} · Cel: ${res.guestPhone}</p>
            <p>Email: ${emailLabel} · DNI: ${res.guestDni}</p>
          </div>
          <button class="secondary" data-id="${res.id}">Editar</button>
        `;
        item.querySelector('button').addEventListener('click', () => openReservationModal(res));
        pendingReservationList.appendChild(item);
      });
    };

    const renderCoupons = () => {
      const coupons = state.coupons;
      couponList.innerHTML = '';
      if (!coupons.length) {
        couponList.innerHTML = '<p style="color: var(--muted);">No hay códigos creados.</p>';
        return;
      }
      coupons.forEach((coupon) => {
        const item = document.createElement('div');
        item.className = 'reservation-item';
        item.innerHTML = `
          <div>
            <h4>${coupon.code}</h4>
            <p>${coupon.percent}% de descuento · Usos: ${coupon.uses || 0}/${coupon.limit}</p>
            <p>Vence: ${coupon.expires || 'Sin fecha'}</p>
          </div>
          <button class="ghost" data-id="${coupon.id}">Eliminar</button>
        `;
        item.querySelector('button').addEventListener('click', () => deleteCoupon(coupon.id));
        couponList.appendChild(item);
      });
    };

    const deleteReservation = async (id) => {
      try {
        const data = await apiPost('delete_reservation', { id });
        syncState(data);
        renderCalendar();
        renderReservations();
        renderPendingReservations();
      } catch (error) {
        alert(error.message);
      }
    };

    const deleteCoupon = async (id) => {
      try {
        const data = await apiPost('delete_coupon', { id });
        syncState(data);
        renderCoupons();
      } catch (error) {
        alert(error.message);
      }
    };

    const fillPricingForm = () => {
      const pricing = getPricing();
      document.getElementById('pricePerPerson').value = pricing.pricePerPerson;
      document.getElementById('minNights').value = pricing.minNights;
      document.getElementById('depositPercent').value = pricing.depositPercent;
      document.getElementById('extraGuest').value = pricing.extraGuest;
      document.getElementById('weeklyDiscount').value = pricing.weeklyDiscount;
      document.getElementById('monthlyDiscount').value = pricing.monthlyDiscount;
      document.getElementById('notes').value = pricing.notes;
    };

    const updateTotals = () => {
      const checkIn = document.getElementById('checkIn').value;
      const checkOut = document.getElementById('checkOut').value;
      const guests = Number(document.getElementById('guests').value || 0);
      if (!checkIn || !checkOut || !guests) {
        totalAmountEl.textContent = formatCurrency(0);
        depositAmountEl.textContent = formatCurrency(0);
        return;
      }
      const { total, deposit } = calculatePricing(checkIn, checkOut, guests);
      totalAmountEl.textContent = formatCurrency(total);
      depositAmountEl.textContent = formatCurrency(deposit);
    };
const openReservationModal = (reservation = null) => {
      if (reservation) {
        editingReservationId = reservation.id;
        document.getElementById('checkIn').value = reservation.checkIn;
        document.getElementById('checkOut').value = reservation.checkOut;
        document.getElementById('guests').value = reservation.guests;
        document.getElementById('status').value = reservation.status;
        document.getElementById('guestName').value = reservation.guestName;
        document.getElementById('guestLastName').value = reservation.guestLastName;
        document.getElementById('guestDni').value = reservation.guestDni;
        document.getElementById('guestPhone').value = reservation.guestPhone;
        document.getElementById('guestEmail').value = reservation.guestEmail || '';
        document.getElementById('depositPaid').value = reservation.depositPaid;
        document.getElementById('internalNotes').value = reservation.internalNotes || '';
        reservationModalTitle.textContent = 'Editar reserva';
        reservationSubmit.textContent = 'Guardar cambios';
      } else {
        editingReservationId = null;
        reservationForm.reset();
        reservationModalTitle.textContent = 'Nueva reserva';
        reservationSubmit.textContent = 'Guardar reserva';
      }
      updateTotals();
      modal.classList.add('active');
    };
    pricingForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const pricing = {
        price_per_person: Number(document.getElementById('pricePerPerson').value || 0),
        min_nights: Number(document.getElementById('minNights').value || 1),
        deposit_percent: Number(document.getElementById('depositPercent').value || 0),
        extra_guest: Number(document.getElementById('extraGuest').value || 0),
        weekly_discount: Number(document.getElementById('weeklyDiscount').value || 0),
        monthly_discount: Number(document.getElementById('monthlyDiscount').value || 0),
        notes: document.getElementById('notes').value.trim()
      };
      try {
        const data = await apiPost('save_pricing', pricing);
        syncState(data);
        alert('Configuración guardada');
      } catch (error) {
        alert(error.message);
      }
    });

    couponForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const newCoupon = {
        code: document.getElementById('couponCode').value.trim().toUpperCase(),
        percent: Number(document.getElementById('couponPercent').value || 0),
        limit: Number(document.getElementById('couponLimit').value || 0),
        expires: document.getElementById('couponExpires').value
      };
      try {
        const data = await apiPost('add_coupon', newCoupon);
        syncState(data);
        couponForm.reset();
        renderCoupons();
      } catch (error) {
        alert(error.message);
      }
    });

    reservationForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const newReservation = {
        check_in: document.getElementById('checkIn').value,
        check_out: document.getElementById('checkOut').value,
        guests: Number(document.getElementById('guests').value || 0),
        status: document.getElementById('status').value,
        guest_name: document.getElementById('guestName').value.trim(),
        guest_last_name: document.getElementById('guestLastName').value.trim(),
        guest_dni: document.getElementById('guestDni').value.trim(),
        guest_phone: document.getElementById('guestPhone').value.trim(),
        guest_email: document.getElementById('guestEmail').value.trim(),
        deposit_paid: document.getElementById('depositPaid').value,
        internal_notes: document.getElementById('internalNotes').value.trim()
      };
      try {
        const action = editingReservationId ? 'update_reservation' : 'add_reservation';
        if (editingReservationId) {
          newReservation.id = editingReservationId;
        }
        const data = await apiPost(action, newReservation);
        syncState(data);
        reservationForm.reset();
        modal.classList.remove('active');
        editingReservationId = null;
        renderCalendar();
        renderReservations();
        renderPendingReservations();
      } catch (error) {
        alert(error.message);
      }
    });

    document.getElementById('prevMonth').addEventListener('click', () => {
      currentDate.setMonth(currentDate.getMonth() - 1);
      renderCalendar();
    });

    document.getElementById('nextMonth').addEventListener('click', () => {
      currentDate.setMonth(currentDate.getMonth() + 1);
      renderCalendar();
    });

    openModalBtn.addEventListener('click', () => openReservationModal());
    closeModalBtn.addEventListener('click', () => {
      modal.classList.remove('active');
      editingReservationId = null;
    });
    ['checkIn', 'checkOut', 'guests'].forEach((id) => {
      document.getElementById(id).addEventListener('input', updateTotals);
    });

    const bootstrap = async () => {
      try {
        const data = await apiGet('bootstrap');
        syncState(data);
        fillPricingForm();
        renderCalendar();
        renderReservations();
        renderPendingReservations();
        renderCoupons();
        updateTotals();
        restorePanelOrder();
      } catch (error) {
        alert(error.message);
      }
    };

    bootstrap();

    const dashboardGrid = document.getElementById('dashboardGrid');
    const panelOrderKey = 'cabana_panel_order';

    const getPanelOrder = () => {
      try {
        const saved = localStorage.getItem(panelOrderKey);
        return saved ? JSON.parse(saved) : null;
      } catch (error) {
        return null;
      }
    };

    const savePanelOrder = () => {
      const ids = Array.from(dashboardGrid.children).map((card) => card.dataset.panel);
      localStorage.setItem(panelOrderKey, JSON.stringify(ids));
    };

    const restorePanelOrder = () => {
      const order = getPanelOrder();
      if (!order) return;
      order.forEach((id) => {
        const card = dashboardGrid.querySelector(`[data-panel="${id}"]`);
        if (card) dashboardGrid.appendChild(card);
      });
    };

    let draggedPanel = null;
    dashboardGrid.querySelectorAll('.card[draggable="true"]').forEach((card) => {
      card.addEventListener('dragstart', (event) => {
        draggedPanel = card;
        card.classList.add('dragging');
        event.dataTransfer.effectAllowed = 'move';
      });
      card.addEventListener('dragend', () => {
        if (draggedPanel) {
          draggedPanel.classList.remove('dragging');
          draggedPanel = null;
        }
        savePanelOrder();
      });
    });

    dashboardGrid.addEventListener('dragover', (event) => {
      event.preventDefault();
      const target = event.target.closest('.card[draggable="true"]');
      if (!target || target === draggedPanel) return;
      const bounds = target.getBoundingClientRect();
      const shouldInsertBefore = event.clientY < bounds.top + bounds.height / 2;
      dashboardGrid.insertBefore(draggedPanel, shouldInsertBefore ? target : target.nextSibling);
    });
  </script>
</body>
</html>