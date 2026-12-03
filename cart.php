<?php
// ============================================================
//  cart.php — Shopping Cart & Checkout
//  BIT306CO Project-V — Online Bookstore
// ============================================================
require 'config.php';
if (!isLoggedIn()) redirect('auth.php');

$user_id = $_SESSION['user_id'];

// --- ADD to cart ---
if (isset($_GET['add'])) {
    $book_id = (int)$_GET['add'];
    $check   = mysqli_query($conn, "SELECT cart_id, quantity FROM cart WHERE user_id=$user_id AND book_id=$book_id");
    if (mysqli_num_rows($check) > 0) {
        $row = mysqli_fetch_assoc($check);
        mysqli_query($conn, "UPDATE cart SET quantity=".($row['quantity']+1)." WHERE cart_id={$row['cart_id']}");
    } else {
        mysqli_query($conn, "INSERT INTO cart (user_id, book_id, quantity) VALUES ($user_id, $book_id, 1)");
    }
    redirect('cart.php');
}

// --- REMOVE from cart ---
if (isset($_GET['remove'])) {
    $cid = (int)$_GET['remove'];
    mysqli_query($conn, "DELETE FROM cart WHERE cart_id=$cid AND user_id=$user_id");
    redirect('cart.php');
}

// --- UPDATE quantities ---
if (isset($_POST['update'])) {
    foreach ($_POST['qty'] as $cid => $qty) {
        $cid = (int)$cid; $qty = max(1, (int)$qty);
        mysqli_query($conn, "UPDATE cart SET quantity=$qty WHERE cart_id=$cid AND user_id=$user_id");
    }
    redirect('cart.php');
}

// --- PLACE ORDER ---
if (isset($_POST['place_order'])) {
    $address  = clean($conn, $_POST['address']);
    $payment  = clean($conn, $_POST['payment_mode']);

    $cart_items = mysqli_query($conn,
        "SELECT c.*, b.price, b.stock FROM cart c
         JOIN books b ON c.book_id = b.book_id
         WHERE c.user_id = $user_id"
    );

    if (mysqli_num_rows($cart_items) === 0) {
        $error = "Your cart is empty!";
    } else {
        $total = 0; $items = [];
        while ($item = mysqli_fetch_assoc($cart_items)) {
            $total  += $item['price'] * $item['quantity'];
            $items[] = $item;
        }

        // 1. Insert into orders table
        mysqli_query($conn,
            "INSERT INTO orders (user_id, total_amount, status, payment_mode, address)
             VALUES ($user_id, $total, 'pending', '$payment', '$address')"
        );
        $order_id = mysqli_insert_id($conn);

        // 2. Insert order items and reduce stock
        foreach ($items as $item) {
            $bid = $item['book_id']; $qty = $item['quantity']; $price = $item['price'];
            mysqli_query($conn,
                "INSERT INTO order_items (order_id, book_id, quantity, unit_price)
                 VALUES ($order_id, $bid, $qty, $price)"
            );
            mysqli_query($conn, "UPDATE books SET stock = stock - $qty WHERE book_id = $bid");
        }

        // 3. Insert into payments table (NEW — matches ER diagram)
        $pay_status = ($payment === 'online') ? 'completed' : 'pending';
        mysqli_query($conn,
            "INSERT INTO payments (order_id, amount, payment_mode, status)
             VALUES ($order_id, $total, '$payment', '$pay_status')"
        );

        // 4. Clear cart
        mysqli_query($conn, "DELETE FROM cart WHERE user_id = $user_id");

        // 5. Redirect to orders page
        redirect("orders.php?success=$order_id");
    }
}

// Fetch cart items
$cart  = mysqli_query($conn,
    "SELECT c.cart_id, c.quantity, b.book_id, b.title, b.author,
            b.price, b.image, b.stock
     FROM cart c
     JOIN books b ON c.book_id = b.book_id
     WHERE c.user_id = $user_id"
);
$total = 0; $rows = [];
while ($row = mysqli_fetch_assoc($cart)) {
    $row['subtotal'] = $row['price'] * $row['quantity'];
    $total += $row['subtotal'];
    $rows[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cart — BookStore</title>
<!-- Bootstrap 5 CSS (Front-End Framework) -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="css/style.css">
<style>
body{background:#0f0f1a;color:#f1f5f9;font-family:'Segoe UI',Arial,sans-serif}
body::before{content:'';position:fixed;inset:0;z-index:-1;background:
  radial-gradient(ellipse at 10% 20%,rgba(37,99,235,.15) 0%,transparent 50%),
  radial-gradient(ellipse at 90% 10%,rgba(124,58,237,.12) 0%,transparent 50%),
  linear-gradient(135deg,#0f0f1a 0%,#0d1117 100%)}
#scroll-progress{position:fixed;top:0;left:0;height:3px;width:0;background:linear-gradient(90deg,#2563eb,#7c3aed,#ec4899);z-index:9999}

/* Navbar */
.navbar-dark-custom{background:rgba(10,10,20,.95)!important;backdrop-filter:blur(20px);border-bottom:1px solid rgba(255,255,255,.07);height:80px}
.logo-box{width:42px;height:42px;background:linear-gradient(135deg,#2563eb,#7c3aed);border-radius:12px;display:inline-flex;align-items:center;justify-content:center;font-size:20px;margin-right:10px;box-shadow:0 4px 14px rgba(37,99,235,.4)}
.brand-text{font-size:22px;font-weight:900;background:linear-gradient(135deg,#60a5fa,#a78bfa);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.brand-sub{font-size:10px;color:rgba(255,255,255,.3);display:block;letter-spacing:.05em;margin-top:-4px}
.nav-link-c{color:rgba(255,255,255,.7)!important;font-weight:500;padding:8px 16px!important;border-radius:22px;transition:all .2s}
.nav-link-c:hover{background:rgba(255,255,255,.1)!important;color:#fff!important}
.nav-link-c.active-link{background:rgba(37,99,235,.2)!important;color:#60a5fa!important}

/* Page */
.page-heading{font-size:26px;font-weight:900;background:linear-gradient(135deg,#f1f5f9,#60a5fa);-webkit-background-clip:text;-webkit-text-fill-color:transparent}

/* Empty cart */
.empty-icon{font-size:72px;animation:float 3s ease-in-out infinite}
@keyframes float{0%,100%{transform:translateY(0)}50%{transform:translateY(-12px)}}
.btn-browse{background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;border:none;padding:13px 32px;border-radius:14px;font-weight:700;font-size:15px;box-shadow:0 6px 20px rgba(37,99,235,.35);transition:all .2s;text-decoration:none;display:inline-block}
.btn-browse:hover{transform:translateY(-2px);color:#fff;text-decoration:none}

/* Cart items card */
.cart-card{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.08)!important;border-radius:20px!important;overflow:hidden;backdrop-filter:blur(12px)}
.cart-header{padding:16px 22px;background:rgba(255,255,255,.04);border-bottom:1px solid rgba(255,255,255,.07)}
.cart-header-title{font-size:15px;font-weight:700;color:#f1f5f9}
.item-count-pill{background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;font-size:11px;font-weight:700;padding:2px 10px;border-radius:20px}

/* Cart item row */
.cart-item-row{display:flex;align-items:center;gap:16px;padding:14px 22px;border-bottom:1px solid rgba(255,255,255,.05);transition:background .2s}
.cart-item-row:hover{background:rgba(255,255,255,.03)}
.cart-item-row:last-child{border-bottom:none}
.item-img{width:52px;height:68px;object-fit:cover;border-radius:10px;border:1px solid rgba(255,255,255,.1);box-shadow:0 3px 10px rgba(0,0,0,.3);flex-shrink:0}
.item-title{font-size:14px;font-weight:700;color:#f1f5f9}
.item-author{font-size:12px;color:rgba(255,255,255,.4)}
.item-unit{font-size:12px;color:rgba(255,255,255,.35)}
.qty-wrap{display:flex;align-items:center;gap:0;background:rgba(255,255,255,.07);border-radius:10px;overflow:hidden;border:1px solid rgba(255,255,255,.1)}
.qty-btn{width:30px;height:30px;border:none;background:transparent;color:rgba(255,255,255,.6);cursor:pointer;font-size:15px;transition:all .15s;display:flex;align-items:center;justify-content:center}
.qty-btn:hover{background:rgba(255,255,255,.12);color:#fff}
.qty-inp{width:36px;height:30px;border:none;background:transparent;color:#f1f5f9;text-align:center;font-size:14px;font-weight:600;border-left:1px solid rgba(255,255,255,.1);border-right:1px solid rgba(255,255,255,.1)}
.item-subtotal{font-size:15px;font-weight:800;background:linear-gradient(135deg,#60a5fa,#a78bfa);-webkit-background-clip:text;-webkit-text-fill-color:transparent;min-width:90px;text-align:right}
.remove-btn{width:28px;height:28px;border:none;background:rgba(239,68,68,.12);color:#f87171;border-radius:8px;cursor:pointer;font-size:13px;transition:all .2s;display:flex;align-items:center;justify-content:center;border:1px solid rgba(239,68,68,.2)}
.remove-btn:hover{background:rgba(239,68,68,.22);transform:scale(1.1)}
.cart-actions{padding:14px 22px;border-top:1px solid rgba(255,255,255,.06);background:rgba(255,255,255,.02)}
.btn-update{padding:8px 20px;background:rgba(255,255,255,.07);color:rgba(255,255,255,.7);border:1px solid rgba(255,255,255,.12);border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;transition:all .2s}
.btn-update:hover{background:rgba(255,255,255,.12);color:#fff}

/* Summary card */
.summary-card{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.08)!important;border-radius:20px!important;overflow:hidden;backdrop-filter:blur(12px);position:sticky;top:90px}
.summary-header{padding:18px 22px;background:linear-gradient(135deg,#2563eb,#7c3aed)}
.summary-header-title{font-size:16px;font-weight:700;color:#fff}
.summary-body{padding:20px 22px}
.summary-row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid rgba(255,255,255,.05);font-size:14px;color:rgba(255,255,255,.6)}
.summary-row:last-of-type{border-bottom:none}
.summary-total{display:flex;justify-content:space-between;padding:14px 0 0;border-top:2px solid rgba(255,255,255,.08);margin-top:4px}
.total-label{font-size:16px;font-weight:700;color:#f1f5f9}
.total-amount{font-size:22px;font-weight:900;background:linear-gradient(135deg,#60a5fa,#a78bfa);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.form-label-c{font-size:11px;font-weight:700;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:.06em;margin:14px 0 6px;display:block}
.form-control-c{width:100%;padding:10px 12px;border:1.5px solid rgba(255,255,255,.1);border-radius:12px;font-size:14px;background:rgba(255,255,255,.06);color:#f1f5f9;outline:none;transition:all .2s;font-family:inherit}
.form-control-c:focus{border-color:#2563eb;background:rgba(37,99,235,.08)}
.form-control-c::placeholder{color:rgba(255,255,255,.2)}

/* Payment options */
.pay-option{border:1.5px solid rgba(255,255,255,.1);border-radius:12px;padding:11px 14px;display:flex;align-items:center;gap:12px;cursor:pointer;transition:all .2s;margin-bottom:8px}
.pay-option.sel-cod{border-color:#22c55e;background:rgba(34,197,94,.08)}
.pay-option.sel-online{border-color:#2563eb;background:rgba(37,99,235,.08)}
.pay-option input{accent-color:#2563eb;width:15px;height:15px}
.pay-title{font-size:13px;font-weight:600;color:#f1f5f9}
.pay-desc{font-size:11px;color:rgba(255,255,255,.4)}

/* Online payment form */
.online-form{background:rgba(37,99,235,.08);border:1px solid rgba(37,99,235,.2);border-radius:14px;padding:16px;margin-bottom:14px;display:none}
.online-form.show{display:block;animation:slideDown .3s ease}
@keyframes slideDown{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
.card-input{width:100%;padding:9px 12px;border:1.5px solid rgba(255,255,255,.1);border-radius:10px;font-size:13px;background:rgba(255,255,255,.06);color:#f1f5f9;outline:none;font-family:monospace;letter-spacing:2px;margin-bottom:8px;transition:border-color .2s}
.card-input:focus{border-color:#2563eb}
.card-input::placeholder{color:rgba(255,255,255,.25);letter-spacing:normal}
.secure-note{font-size:11px;color:rgba(255,255,255,.3);margin-top:8px}

/* Place order button */
.place-btn{width:100%;padding:15px;background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;border:none;border-radius:14px;font-size:15px;font-weight:700;cursor:pointer;transition:all .25s;box-shadow:0 6px 20px rgba(37,99,235,.35);position:relative;overflow:hidden;margin-top:14px}
.place-btn:hover{transform:translateY(-2px);box-shadow:0 10px 30px rgba(37,99,235,.45)}
.ripple-fx{position:absolute;border-radius:50%;background:rgba(255,255,255,.3);transform:scale(0);animation:ripAnim .6s linear;pointer-events:none}
@keyframes ripAnim{to{transform:scale(4);opacity:0}}

/* Error */
.err-box{background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);border-radius:12px;padding:12px 16px;color:#f87171;font-size:14px;margin-bottom:20px}

/* FAB */
.fab{position:fixed;bottom:28px;right:28px;width:48px;height:48px;background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;border:none;border-radius:50%;cursor:pointer;font-size:18px;box-shadow:0 6px 20px rgba(37,99,235,.4);opacity:0;transform:translateY(10px);transition:all .3s;z-index:999;display:flex;align-items:center;justify-content:center}
.fab.show{opacity:1;transform:translateY(0)}
.fab:hover{transform:scale(1.1)}
</style>
</head>
<body>
<div id="scroll-progress"></div>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark navbar-dark-custom sticky-top">
  <div class="container-fluid px-4">
    <a class="navbar-brand d-flex align-items-center" href="index.php">
      <span class="logo-box">📚</span>
      <div><div class="brand-text">BookStore</div><div class="brand-sub">YOUR READING PARADISE</div></div>
    </a>
    <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMenu">
      <div class="navbar-nav ms-auto align-items-center gap-1">
        <a href="index.php" class="nav-link nav-link-c">🏠 Home</a>
        <a href="cart.php" class="nav-link nav-link-c active-link">🛒 Cart (<?= count($rows) ?>)</a>
        <a href="orders.php" class="nav-link nav-link-c">📦 My Orders</a>
        <a href="logout.php" class="nav-link nav-link-c">👋 Logout</a>
      </div>
    </div>
  </div>
</nav>

<div class="container-fluid px-4 py-4">
  <div class="page-heading mb-4">🛒 Shopping Cart</div>

  <?php if (isset($error)): ?>
    <div class="err-box">⚠️ <?= $error ?></div>
  <?php endif; ?>

  <?php if (empty($rows)): ?>
  <!-- EMPTY CART -->
  <div class="text-center py-5">
    <div class="empty-icon mb-3">🛒</div>
    <h4 style="color:#f1f5f9;font-weight:700;margin-bottom:8px">Your cart is empty!</h4>
    <p style="color:rgba(255,255,255,.4);margin-bottom:24px">You haven't added any books yet.</p>
    <a href="index.php" class="btn-browse">Browse Books →</a>
  </div>

  <?php else: ?>
  <div class="row g-4">

    <!-- CART ITEMS -->
    <div class="col-lg-8">
      <div class="card cart-card border-0">
        <div class="cart-header d-flex justify-content-between align-items-center">
          <span class="cart-header-title">🛒 Your Items</span>
          <span class="item-count-pill"><?= count($rows) ?> item<?= count($rows)>1?'s':'' ?></span>
        </div>

        <form method="POST" id="cart-form">
        <?php foreach ($rows as $i => $item): ?>
        <div class="cart-item-row" id="item-<?= $item['cart_id'] ?>">
          <img src="images/<?= $item['image'] ?>"
               class="item-img"
               onerror="this.src='images/default.jpg'"
               alt="<?= htmlspecialchars($item['title']) ?>">
          <div style="flex:1">
            <div class="item-title"><?= htmlspecialchars($item['title']) ?></div>
            <div class="item-author">by <?= htmlspecialchars($item['author']) ?></div>
            <div class="item-unit">Rs. <?= number_format($item['price'],2) ?> each</div>
          </div>
          <div class="qty-wrap">
            <button type="button" class="qty-btn" onclick="changeQty(<?= $item['cart_id'] ?>, -1, <?= $item['stock'] ?>)">−</button>
            <input type="number" class="qty-inp"
                   id="qty-<?= $item['cart_id'] ?>"
                   name="qty[<?= $item['cart_id'] ?>]"
                   value="<?= $item['quantity'] ?>"
                   min="1" max="<?= $item['stock'] ?>"
                   onchange="updateSub(<?= $item['cart_id'] ?>, <?= $item['price'] ?>)">
            <button type="button" class="qty-btn" onclick="changeQty(<?= $item['cart_id'] ?>, 1, <?= $item['stock'] ?>)">+</button>
          </div>
          <div class="item-subtotal" id="sub-<?= $item['cart_id'] ?>">
            Rs. <?= number_format($item['subtotal'],2) ?>
          </div>
          <a href="?remove=<?= $item['cart_id'] ?>" class="remove-btn" title="Remove"
             onclick="animRemove(this);return false;">✕</a>
        </div>
        <?php endforeach; ?>

        <div class="cart-actions d-flex justify-content-end">
          <button type="submit" name="update" class="btn-update">🔄 Update Cart</button>
        </div>
        </form>
      </div>
    </div>

    <!-- ORDER SUMMARY -->
    <div class="col-lg-4">
      <div class="card summary-card border-0">
        <div class="summary-header">
          <div class="summary-header-title">📋 Order Summary</div>
        </div>
        <div class="summary-body">
          <div class="summary-row"><span>Subtotal</span><strong id="cart-total" style="color:#f1f5f9">Rs. <?= number_format($total,2) ?></strong></div>
          <div class="summary-row"><span>Shipping</span><strong style="color:#4ade80">✓ Free</strong></div>
          <div class="summary-row"><span>Discount</span><strong style="color:#f1f5f9">Rs. 0.00</strong></div>
          <div class="summary-total">
            <span class="total-label">Total</span>
            <span class="total-amount" id="grand-total">Rs. <?= number_format($total,2) ?></span>
          </div>

          <form method="POST">
            <?php foreach ($rows as $item): ?>
            <input type="hidden" name="qty[<?= $item['cart_id'] ?>]" id="hqty-<?= $item['cart_id'] ?>" value="<?= $item['quantity'] ?>">
            <?php endforeach; ?>

            <!-- PAYMENT METHOD -->
            <div class="form-label-c">Payment Method</div>

            <label class="pay-option sel-cod" id="lbl-cod">
              <input type="radio" name="payment_mode" value="cod" checked onchange="stylePayment()">
              <span style="font-size:20px">💵</span>
              <div><div class="pay-title">Cash on Delivery</div><div class="pay-desc">Pay when order arrives</div></div>
            </label>

            <label class="pay-option" id="lbl-online">
              <input type="radio" name="payment_mode" value="online" onchange="stylePayment()">
              <span style="font-size:20px">💳</span>
              <div><div class="pay-title">Online Payment</div><div class="pay-desc">Pay now securely</div></div>
            </label>

            <!-- ONLINE PAYMENT FORM -->
            <div class="online-form" id="online-form">
              <div style="font-size:11px;font-weight:700;color:rgba(255,255,255,.4);text-transform:uppercase;letter-spacing:.06em;margin-bottom:10px">💳 Card Details</div>
              <input type="text" id="card-num" class="card-input" maxlength="19" placeholder="1234 5678 9012 3456" oninput="fmtCard(this)">
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                <input type="text" id="card-exp" class="card-input" maxlength="5" placeholder="MM/YY" oninput="fmtExp(this)">
                <input type="text" id="card-cvv" class="card-input" maxlength="3" placeholder="CVV" style="letter-spacing:4px">
              </div>
              <input type="text" id="card-name" class="card-input" placeholder="Name on card">
              <div class="secure-note">🔒 Your card details are secure and encrypted</div>
            </div>

            <!-- DELIVERY ADDRESS -->
            <label class="form-label-c">Delivery Address</label>
            <textarea name="address" class="form-control-c" rows="3"
                      placeholder="Enter your full delivery address..." required></textarea>

            <!-- PLACE ORDER BUTTON -->
            <button type="submit" name="place_order" class="place-btn" id="place-btn" onclick="ripple(event,this)">
              🚀 Place Order — Rs. <?= number_format($total,2) ?>
            </button>
          </form>
        </div>
      </div>
    </div>

  </div>
  <?php endif; ?>
</div>

<button class="fab" id="fab" onclick="window.scrollTo({top:0,behavior:'smooth'})">↑</button>

<!-- Bootstrap 5 JS (Front-End Framework) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const prices = {<?php foreach($rows as $r): ?><?=$r['cart_id']?>:<?=$r['price']?>,<?php endforeach; ?>};

// +/- quantity buttons
function changeQty(id, delta, max) {
  const inp = document.getElementById('qty-'+id);
  let val = parseInt(inp.value) + delta;
  if (val < 1) val = 1;
  if (val > max) val = max;
  inp.value = val;
  const h = document.getElementById('hqty-'+id);
  if (h) h.value = val;
  updateSub(id, prices[id]);
}

// Update subtotal live
function updateSub(id, price) {
  const qty   = parseInt(document.getElementById('qty-'+id).value) || 1;
  const sub   = qty * price;
  document.getElementById('sub-'+id).textContent = 'Rs. ' + sub.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g,',');
  updateTotal();
}

// Update total
function updateTotal() {
  let t = 0;
  Object.keys(prices).forEach(id => {
    const q = parseInt(document.getElementById('qty-'+id)?.value) || 0;
    t += q * prices[id];
  });
  const fmt = 'Rs. ' + t.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g,',');
  const ct  = document.getElementById('cart-total');
  const gt  = document.getElementById('grand-total');
  if (ct) ct.textContent = fmt;
  if (gt) gt.textContent = fmt;
}

// Remove animation
function animRemove(link) {
  const row = link.closest('.cart-item-row');
  row.style.transition = 'all .3s';
  row.style.opacity = '0';
  row.style.transform = 'translateX(20px)';
  setTimeout(() => window.location = link.href, 300);
}

// Payment option styling + show/hide card form
function stylePayment() {
  const cod = document.querySelector('input[value="cod"]').checked;
  document.getElementById('lbl-cod').className    = 'pay-option' + (cod ? ' sel-cod' : '');
  document.getElementById('lbl-online').className = 'pay-option' + (!cod ? ' sel-online' : '');
  document.getElementById('online-form').className = 'online-form' + (!cod ? ' show' : '');
  const btn = document.getElementById('place-btn');
  const gt  = document.getElementById('grand-total');
  if (btn && gt) {
    btn.innerHTML = cod
      ? '🚀 Place Order — ' + gt.textContent
      : '💳 Pay Now & Place Order';
  }
}

// Card number formatter (1234 5678 9012 3456)
function fmtCard(inp) {
  let v = inp.value.replace(/\D/g,'').substring(0,16);
  let p = [];
  for (let i=0; i<v.length; i+=4) p.push(v.substring(i,i+4));
  inp.value = p.join(' ');
  inp.style.borderColor = v.length===16 ? '#22c55e' : 'rgba(255,255,255,.1)';
}

// Expiry formatter (MM/YY)
function fmtExp(inp) {
  let v = inp.value.replace(/\D/g,'').substring(0,4);
  if (v.length >= 2) v = v.substring(0,2)+'/'+v.substring(2);
  inp.value = v;
}

// Ripple effect on place order button
function ripple(e, btn) {
  const r    = document.createElement('span');
  const rect = btn.getBoundingClientRect();
  const size = Math.max(rect.width, rect.height);
  r.className = 'ripple-fx';
  r.style.cssText = `width:${size}px;height:${size}px;left:${e.clientX-rect.left-size/2}px;top:${e.clientY-rect.top-size/2}px`;
  btn.appendChild(r);
  setTimeout(() => r.remove(), 600);
}

// Scroll progress + FAB
window.addEventListener('scroll', () => {
  const el = document.documentElement;
  document.getElementById('scroll-progress').style.width = (el.scrollTop/(el.scrollHeight-el.clientHeight)*100)+'%';
  document.getElementById('fab').classList.toggle('show', window.scrollY > 200);
});

// Attach qty input listeners
document.querySelectorAll('.qty-inp').forEach(inp => {
  inp.addEventListener('input', () => {
    const id = inp.name.match(/\d+/)[0];
    updateSub(id, prices[id]);
  });
});
</script>
</body>
</html>
