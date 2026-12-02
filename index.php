<?php
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Buy, sell, and request moving help from students nearby.">
  <title>Campus Marketplace</title>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">
  <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
  <header class="site-header">
    <a href="#marketplace" class="brand" data-view="marketplace">
      <svg class="brand-mark" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="9" fill="#f5a524"/><path d="M8 13.5 16 9l8 4.5v9L16 27l-8-4.5z" fill="#fff"/><path d="M8 13.5 16 18l8-4.5M16 18v9" fill="none" stroke="#1b2a4e" stroke-width="1.8" stroke-linejoin="round"/></svg>
      <span>Campus Marketplace</span>
    </a>
    <nav aria-label="Main navigation">
      <button class="nav-button active" data-view="marketplace">Marketplace</button>
      <button class="nav-button" data-view="help">Moving help</button>
      <button class="nav-button" data-view="mine">My posts</button>
      <button class="nav-button" data-view="messages">Messages</button>
    </nav>
    <div class="account-actions">
      <button type="button" id="account-name" class="account-name" data-view="profile" aria-label="Open your profile" hidden></button>
      <button class="button secondary" id="sign-in-button">Sign in</button>
      <button class="button secondary" id="sign-out-button" hidden>Sign out</button>
    </div>
  </header>

  <main class="container">
    <section class="verification-banner" id="verification-banner" aria-labelledby="verification-title" hidden>
      <span class="verification-icon" aria-hidden="true">✉</span>
      <div>
        <h2 id="verification-title">Check your email to earn a verification badge</h2>
        <p id="verification-message" role="status" aria-live="polite">Open the verification link in your inbox. If you don’t see it, check your spam or junk folder.</p>
        <button type="button" class="button secondary" id="resend-verification">Resend verification email</button>
      </div>
    </section>
    <h1 id="page-title" class="visually-hidden">Items for sale</h1>

    <section id="marketplace-view" class="view-panel">
      <div class="browse-layout"><div class="browse-content">
      <div class="browse-toolbar"><label class="browse-search">Search<input id="search" type="search" placeholder="Try “desk”, “lamp”, or “West Hall”"></label><button class="button primary" data-open-form="listing">List an item</button></div>
      <details id="marketplace-map-panel" class="route-map-panel"><summary>View items on map</summary><div id="marketplace-map" class="route-map" aria-label="Map of available items"></div><p id="marketplace-map-status" role="status">Only items with map locations are shown.</p></details>
      <div class="card-grid" id="listing-grid"></div></div>
      <details class="filter-panel" open><summary>Filters</summary><div class="filters">
        <label>Category<select id="category-filter"><option value="all">All categories</option><option>Furniture</option><option>Appliances</option><option>Electronics</option><option>Clothing</option><option>School supplies</option><option>Other</option></select></label>
        <label>Condition<select id="condition-filter"><option value="all">Any condition</option><option>Like new</option><option>Good</option><option>Fair</option><option>Well loved</option></select></label>
        <label>Sort by<select id="price-sort"><option value="newest">Newest</option><option value="low">Price: low to high</option><option value="high">Price: high to low</option></select></label>
        <details class="filter-group" name="listing-filter-group"><summary>Price</summary><fieldset><legend>Price presets</legend><label><input type="checkbox" name="listing-price-preset" value="0:10"> $0–$10</label><label><input type="checkbox" name="listing-price-preset" value="10:50"> $10–$50</label><label><input type="checkbox" name="listing-price-preset" value="50:100"> $50–$100</label><label><input type="checkbox" name="listing-price-preset" value="100:"> $100+</label></fieldset></details>
        <details class="filter-group" name="listing-filter-group"><summary>Weight</summary><div class="filter-range"><label>Min weight (lb)<input id="listing-min-weight" type="number" min="0" step="0.01"></label><label>Max weight (lb)<input id="listing-max-weight" type="number" min="0" step="0.01"></label></div><fieldset><legend>Weight presets</legend><label><input type="checkbox" name="listing-weight-preset" value="0:25"> Up to 25 lb</label><label><input type="checkbox" name="listing-weight-preset" value="25:100"> 25–100 lb</label><label><input type="checkbox" name="listing-weight-preset" value="100:200"> 100–200 lb</label><label><input type="checkbox" name="listing-weight-preset" value="200:"> 200+ lb</label></fieldset></details>
        <button type="button" class="button secondary" data-clear-filters>Clear filters</button>
      </div></details></div>
    </section>

    <section id="help-view" class="view-panel" hidden>
      <div class="browse-layout"><div class="browse-content">
      <div class="browse-toolbar">
        <label class="browse-search">Search<input id="help-search" type="search" placeholder="Title, details, or location"></label>
        <button class="button primary" data-open-form="help">Post moving help</button>
      </div>
      <div class="help-list" id="help-list"></div></div>
      <details class="filter-panel" open><summary>Filters</summary><div class="filters"><label>Type<select id="help-type-filter"><option value="all">All types</option><option>Delivery</option><option>Moving &amp; lifting</option><option>Hauling</option><option>Driving</option></select></label><label>Sort by estimated time<select id="help-sort"><option value="newest">Newest</option><option value="shortest">Shortest first</option><option value="longest">Longest first</option></select></label>
        <details class="filter-group" name="help-filter-group"><summary>Offer</summary><div class="filter-range"><label>Minimum offer ($)<input id="help-min-offer" type="number" min="0" step="0.01"></label><label>Maximum offer ($)<input id="help-max-offer" type="number" min="0" step="0.01"></label></div><fieldset><legend>Offer presets</legend><label><input type="checkbox" name="help-offer-preset" value="0:10"> $0–$10</label><label><input type="checkbox" name="help-offer-preset" value="10:50"> $10–$50</label><label><input type="checkbox" name="help-offer-preset" value="50:100"> $50–$100</label><label><input type="checkbox" name="help-offer-preset" value="100:"> $100+</label></fieldset></details>
        <details class="filter-group" name="help-filter-group"><summary>Weight</summary><div class="filter-range"><label>Min weight (lb)<input id="help-min-weight" type="number" min="0" step="0.01"></label><label>Max weight (lb)<input id="help-max-weight" type="number" min="0" step="0.01"></label></div><fieldset><legend>Weight presets</legend><label><input type="checkbox" name="help-weight-preset" value="0:25"> Up to 25 lb</label><label><input type="checkbox" name="help-weight-preset" value="25:100"> 25–100 lb</label><label><input type="checkbox" name="help-weight-preset" value="100:200"> 100–200 lb</label><label><input type="checkbox" name="help-weight-preset" value="200:"> 200+ lb</label></fieldset></details>
        <details class="filter-group" name="help-filter-group"><summary>Time</summary><div class="filter-range"><label>Min time (minutes)<input id="help-min-time" type="number" min="1" step="1"></label><label>Max time (minutes)<input id="help-max-time" type="number" min="1" step="1"></label></div><fieldset><legend>Time presets</legend><label><input type="checkbox" name="help-time-preset" value="0:30"> Up to 30 min</label><label><input type="checkbox" name="help-time-preset" value="30:60"> 30–60 min</label><label><input type="checkbox" name="help-time-preset" value="60:120"> 1–2 hours</label><label><input type="checkbox" name="help-time-preset" value="120:"> 2+ hours</label></fieldset></details><button type="button" class="button secondary" id="clear-help-filters">Clear filters</button>
      </div></details></div>
    </section>

    <section id="mine-view" class="view-panel" hidden>
      <div class="summary" id="mine-summary"></div>
      <div class="my-posts-grid">
        <div><h2 class="section-title">🏷️ My listings</h2><div id="my-listings" class="post-list"></div></div>
        <div><h2 class="section-title">🚚 My help posts</h2><div id="my-help" class="post-list"></div></div>
      </div>
      <h2 class="section-title">Reservations</h2><div id="reservation-list" class="post-list"></div>
    </section>

    <section id="messages-view" class="view-panel" hidden>
      <div class="messages-layout">
        <div id="conversation-list" class="post-list"></div>
        <div id="conversation-panel" class="conversation-panel" hidden>
          <div id="conversation-heading"></div>
          <div id="mover-rating"></div>
          <form id="locations-form" class="post-form">
            <p id="locations-owner-note" hidden>Only the post owner can change these locations.</p>
            <div class="form-row">
              <label>Pickup location<input name="pickup_location" maxlength="120"></label>
              <label>Drop-off location<input name="dropoff_location" maxlength="120"></label>
            </div>
            <div class="form-actions"><button type="submit" class="button secondary">Save locations</button></div>
          </form>
          <div id="message-list" class="message-list" aria-live="polite"></div>
          <form id="message-form" class="message-form">
            <label>Message<textarea name="body" required maxlength="1000" rows="2"></textarea></label>
            <button type="submit" class="button primary">Send</button>
          </form>
        </div>
      </div>
    </section>

    <section id="profile-view" class="view-panel" hidden>
      <form id="profile-form" class="post-form profile-form">
        <div id="profile-status"></div>
        <label>Name<input name="name" required maxlength="80"></label>
        <label>Residence<input name="residence" maxlength="100" placeholder="Dorm or apartment"></label>
        <label>Bio<textarea name="bio" maxlength="300" rows="4"></textarea></label>
        <label>Profile photo (at least 200 × 200 pixels)<input id="profile-avatar" type="file" accept="image/png,image/jpeg,image/webp"></label>
        <div class="form-actions"><button type="submit" class="button primary">Save profile</button></div>
      </form>
      <div id="profile-listings"></div>
    </section>

    <div class="empty-state" id="empty-state" hidden></div>
  </main>

  <dialog id="post-dialog">
    <div class="dialog-heading"><h2 id="form-title">List an item</h2><button class="icon-button" data-close-dialog aria-label="Close">×</button></div>

    <form id="listing-form" class="post-form">
      <input type="hidden" name="id">
      <p class="required-note"><span class="required-mark" aria-hidden="true">*</span> Required field</p>
      <label>Item name<input name="name" required maxlength="80"></label>
      <label>Description<textarea name="description" required maxlength="800" rows="4"></textarea></label>
      <label>Estimated weight (lb, optional)<input name="weight_lb" type="number" min="0.01" max="10000" step="0.01"></label>
      <div class="form-row">
        <label>Price ($)<input name="price" type="number" required min="0" max="100000" step="0.01"></label>
        <label>Category<select name="category" required><option value="">Select category</option><option>Furniture</option><option>Appliances</option><option>Electronics</option><option>Clothing</option><option>School supplies</option><option>Other</option></select></label>
      </div>
      <label id="category-detail-field" hidden><span>Category name<span class="required-mark" aria-hidden="true">*</span></span><input name="category_detail" maxlength="40" placeholder="e.g. Sports equipment"></label>
      <div class="form-row">
        <label>Condition<select name="condition" required><option value="">Select condition</option><option>Like new</option><option>Good</option><option>Fair</option><option>Well loved</option></select></label>
        <label>Pickup location<input name="location" required maxlength="100"></label>
      </div>
      <details id="listing-pin-panel" class="route-map-panel"><summary>Set pickup location on map (optional)</summary><div id="listing-pin-map" class="route-map" aria-label="Choose item pickup location"></div><p id="listing-pin-status" role="status"></p></details>
      <label>Photos (up to 4)<input id="item-photos" name="photos" type="file" accept="image/png,image/jpeg,image/webp" multiple></label>
      <div id="photo-preview" class="photo-preview"></div>
      <div class="form-actions"><button type="button" class="button secondary" data-close-dialog>Cancel</button><button type="submit" class="button primary" id="listing-submit">Publish listing</button></div>
    </form>

    <form id="help-form" class="post-form" hidden>
      <input type="hidden" name="id">
      <p class="required-note"><span class="required-mark" aria-hidden="true">*</span> Required field</p>
      <label>What help do you need?<input name="title" required maxlength="100"></label>
      <div class="form-row"><label>Estimated weight (lb, optional)<input name="weight_lb" type="number" min="0.01" max="10000" step="0.01"></label><label>Estimated completion time (minutes, optional)<input name="duration_minutes" type="number" min="1" max="10080" step="1"></label></div>
      <div class="form-row">
        <label>Type<select name="type" required><option>Delivery</option><option>Moving & lifting</option><option>Hauling</option><option>Driving</option></select></label>
        <label>Cash offer ($)<input name="offer" type="number" required min="1" max="10000" step="1"></label>
      </div>
      <label>Pickup location<input name="from_location" required maxlength="120"></label>
      <label>Drop-off location<input name="to_location" required maxlength="120"></label>
      <p>Select the pickup and drop-off positions on the map.</p>
      <div class="form-row"><button type="button" class="button secondary" id="select-pickup">Set pickup pin</button><button type="button" class="button secondary" id="select-dropoff">Set drop-off pin</button></div>
      <div id="help-pin-map" class="route-map" aria-label="Choose pickup and drop-off locations"></div>
      <p id="help-pin-status" role="status" aria-live="polite"></p>
      <div class="form-row">
        <label>Date<input name="date" type="date" required></label>
        <label>Preferred time<input name="time" type="time" required></label>
      </div>
      <label>Details<textarea name="details" required maxlength="600" rows="4"></textarea></label>
      <label>Item photo (optional)<input id="help-photo" type="file" accept="image/png,image/jpeg,image/webp"></label>
      <div id="help-photo-preview" class="photo-preview"></div>
      <div class="form-actions"><button type="button" class="button secondary" data-close-dialog>Cancel</button><button type="submit" class="button primary" id="help-submit">Post request</button></div>
    </form>
  </dialog>

  <dialog id="detail-dialog">
    <div class="dialog-heading"><h2 id="detail-title"></h2><button class="icon-button" data-close-dialog aria-label="Close">×</button></div>
    <div id="detail-body"></div>
  </dialog>

  <dialog id="user-profile-dialog">
    <div class="dialog-heading"><h2>Student profile</h2><button class="icon-button" data-close-dialog aria-label="Close">×</button></div>
    <div id="user-profile-content"></div>
  </dialog>


  <dialog id="respond-dialog">
    <div class="dialog-heading"><h2 id="respond-title"></h2><button class="icon-button" data-close-dialog aria-label="Close">×</button></div>
    <form id="respond-form" class="post-form">
      <label>Message<textarea name="message" required maxlength="1000" rows="4"></textarea></label>
      <label id="respond-dropoff">Drop-off location (optional)<input name="dropoff_location" maxlength="120"></label>
      <div class="form-actions"><button type="button" class="button secondary" data-close-dialog>Cancel</button><button type="submit" class="button primary">Send response</button></div>
    </form>
  </dialog>

  <dialog id="auth-dialog">
    <div class="dialog-heading"><h2 id="auth-title">Sign in</h2><button class="icon-button" data-close-dialog aria-label="Close">×</button></div>
    <form id="login-form" class="post-form">
      <label>SCU email<input name="email" type="email" required autocomplete="username"></label>
      <label>Password<input name="password" type="password" required autocomplete="current-password"></label>
      <div class="form-actions"><button type="button" class="button secondary" data-auth-mode="register">Create an account</button><button type="submit" class="button primary">Sign in</button></div>
    </form>
    <form id="register-form" class="post-form" hidden>
      <label>Name<input name="name" required maxlength="80" autocomplete="name"></label>
      <label>SCU email<input name="email" type="email" required placeholder="you@scu.edu" autocomplete="username"></label>
      <label>Password (8 to 72 characters)<input name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password"></label>
      <div class="form-actions"><button type="button" class="button secondary" data-auth-mode="login">I have an account</button><button type="submit" class="button primary">Create account</button></div>
    </form>
  </dialog>

  <div id="confirm-overlay" class="confirm-overlay" hidden>
    <div class="confirm-box" role="alertdialog" aria-modal="true"><h2>Remove this post?</h2><p>This action cannot be undone.</p><div class="form-actions"><button class="button secondary" id="confirm-cancel">Cancel</button><button class="button danger" id="confirm-delete">Remove</button></div></div>
  </div>
  <div id="toast" class="toast" role="status" aria-live="polite"></div>
  <script defer src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
  <script type="module" src="assets/app.js?v=2"></script>
</body>
</html>
