import { canRespondToPost, categoryLabel, fillPostForm, filterListings, filterHelpPosts, filterByRanges, filterByPresets, sortByEstimate, isPastSchedule, lastMessagePreview, localDateString, localTimeString, messageSenderName, openHelpPosts, postsOwnedBy, saveConversationInList, savePostInCollection, shouldSendMessageOnKey, splitSearchMatches, verificationReminder, displayPostPhotos } from './marketplace.js';
import { createItemMap, createPickupPicker, createPublishedMap, createRoutePicker, sampleLocationPoint } from './route-map.js';

(() => {
  'use strict';

  const CONVERSATION_REFRESH_MS = 5000;
  const DEFAULT_PHOTO = 'assets/no-photo.svg';
  const SIGNED_IN_VIEWS = ['mine', 'messages', 'profile'];
  const state = { user: null, listings: [], help_posts: [], reservations: [], conversations: [], activeConversationId: '', pendingResponse: null, view: 'marketplace', photos: [], pendingDelete: null };
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const routeMaps = new WeakMap();
  let helpPicker = null;
  let helpPoints = { pickup: null, dropoff: null };
  let helpPhotos = [];
  let itemMap = null;
  let listingPicker = null;
  let listingPoint = null;
  const elements = {
    title: $('#page-title'), dialog: $('#post-dialog'),
    listingForm: $('#listing-form'), helpForm: $('#help-form'), formTitle: $('#form-title'),
    listingGrid: $('#listing-grid'), helpList: $('#help-list'), myListings: $('#my-listings'),
    myHelp: $('#my-help'), summary: $('#mine-summary'), empty: $('#empty-state'),
    search: $('#search'), category: $('#category-filter'), condition: $('#condition-filter'),
    photoInput: $('#item-photos'), photoPreview: $('#photo-preview'), toast: $('#toast'),
    confirmOverlay: $('#confirm-overlay'), authDialog: $('#auth-dialog'), authTitle: $('#auth-title'),
    loginForm: $('#login-form'), registerForm: $('#register-form'), accountName: $('#account-name'),
    signIn: $('#sign-in-button'), signOut: $('#sign-out-button'), detailDialog: $('#detail-dialog'),
    resendVerification: $('#resend-verification'), verificationBanner: $('#verification-banner'), verificationMessage: $('#verification-message'),
    detailTitle: $('#detail-title'), detailBody: $('#detail-body'), respondDialog: $('#respond-dialog'),
    respondTitle: $('#respond-title'), respondForm: $('#respond-form'), respondDropoff: $('#respond-dropoff'),
    conversationList: $('#conversation-list'), conversationPanel: $('#conversation-panel'),
    conversationHeading: $('#conversation-heading'), locationsForm: $('#locations-form'),
    messageList: $('#message-list'), messageForm: $('#message-form'),
    profileForm: $('#profile-form'), profileStatus: $('#profile-status'), profileListings: $('#profile-listings'),
    profileDialog: $('#user-profile-dialog'), profileContent: $('#user-profile-content'),
    categoryDetailField: $('#category-detail-field')
  };

  const escapeHtml = value => String(value ?? '').replace(/[&<>'"]/g, character => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;'
  })[character]);

  const safePhoto = value => {
    const photo = String(value || '');
    return /^(assets\/|data:image\/(png|jpeg|webp);base64,)/.test(photo) ? photo : DEFAULT_PHOTO;
  };

  const money = value => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 2 }).format(Number(value) || 0);
  const dateTime = (date, time) => {
    const parsed = new Date(`${date}T${time || '12:00'}`);
    return Number.isNaN(parsed.getTime()) ? `${date} ${time}` : parsed.toLocaleString([], { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  };

  const messageTime = value => new Date(value).toLocaleString([], { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });

  async function request(resource, { method = 'GET', id = '', action = '', data } = {}) {
    const query = new URLSearchParams({ resource });
    if (id) query.set('id', id);
    if (action) query.set('action', action);
    const response = await fetch(`api.php?${query}`, {
      method,
      headers: data ? { 'Content-Type': 'application/json' } : {},
      body: data ? JSON.stringify(data) : undefined
    });
    const contentType = response.headers.get('content-type') || '';
    if (!contentType.includes('application/json')) throw new Error('The PHP server is not running.');
    const payload = await response.json();
    if (!response.ok) throw new Error(payload.error || 'The request failed.');
    return payload.data;
  }

  async function loadConversations() {
    state.conversations = state.user ? await request('conversations') : [];
  }

  async function loadReservations() {
    state.reservations = state.user ? await request('reservations') : [];
  }

  async function refreshReservations() {
    const userId = state.user?.id;
    if (!userId) return;
    const [reservations, listings] = await Promise.all([request('reservations'), request('listings')]);
    if (state.user?.id !== userId) return;
    state.reservations = reservations;
    state.listings = listings;
    if (state.view === 'mine') renderMine();
  }

  async function loadData() {
    const [user, listings, help] = await Promise.all([request('auth'), request('listings'), request('help')]);
    state.user = user; state.listings = listings; state.help_posts = help;
    await Promise.all([loadConversations(), loadReservations()]);
    renderAccount(); renderAll();
  }

  const CATEGORY_ICONS = { Furniture: '🪑', Appliances: '🔌', Electronics: '💻', Clothing: '👕', 'School supplies': '📚', Other: '📦' };
  const STATUS_LABELS = { available: 'Available', sold: 'Sold', open: 'Open', closed: 'Closed' };
  const AVATAR_COLORS = ['#2457d6', '#d9480f', '#2b8a3e', '#7048e8', '#c2255c', '#0b7285'];
  const VIEW_HEADINGS = {
    marketplace: { title: 'Items for sale' },
    help: { title: 'Moving and delivery help' },
    mine: { title: 'My posts' },
    messages: { title: 'Messages' },
    profile: { title: 'My profile' }
  };

  const cssSlug = value => String(value).toLowerCase().replace(/[^a-z]+/g, '-');

  const iconLabel = (icon, label) => `<span aria-hidden="true">${icon}</span> ${escapeHtml(label)}`;
  const highlightSearch = value => splitSearchMatches(value, elements.search.value).map(part => part.match ? `<mark>${escapeHtml(part.text)}</mark>` : escapeHtml(part.text)).join('');

  const categoryBadge = listing => `<span class="badge category-${cssSlug(listing.category)}">${iconLabel(CATEGORY_ICONS[listing.category] ?? '📦', categoryLabel(listing))}</span>`;

  const statusBadge = status => `<span class="badge status-${cssSlug(status)}">${escapeHtml(STATUS_LABELS[status] ?? status)}</span>`;

  const initials = name => String(name || '?').trim().split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase();

  // The same student always gets the same color, so people are easy to recognize across pages.
  function avatarColor(userId) {
    const hash = [...String(userId || '')].reduce((total, character) => total + character.charCodeAt(0), 0);
    return AVATAR_COLORS[hash % AVATAR_COLORS.length];
  }

  const avatar = user => `<span class="avatar" style="background:${avatarColor(user?.id)}" aria-hidden="true">${user?.avatar ? `<img src="${escapeHtml(safePhoto(user.avatar))}" alt="">` : escapeHtml(initials(user?.name))}</span>`;

  const verificationBadge = user => user?.verified ? '<span class="badge verified">Email verified</span>' : '';

  const personLine = (user, role) => {
    const rating = role === 'Seller' ? user?.seller_rating : null;
    const sellerRating = rating != null ? `<span class="sample-rating" title="Seller rating">${'★'.repeat(Math.round(rating))} (${Number(rating).toFixed(1)})</span>` : '';
    return `<div class="person"><button type="button" class="profile-link" data-profile-id="${escapeHtml(user?.id ?? '')}">${avatar(user)}<span><span class="person-name">${escapeHtml(user?.name ?? 'Unknown student')} ${sellerRating} ${verificationBadge(user)}</span><span class="person-role">${escapeHtml(role)}</span></span></button></div>`;
  };

  function emptyStateHtml({ icon, title, text, action }) {
    const button = action ? `<button class="button primary" ${action.attribute}>${escapeHtml(action.label)}</button>` : '';
    return `<div class="empty-icon" aria-hidden="true">${icon}</div><h2>${escapeHtml(title)}</h2><p>${escapeHtml(text)}</p>${button}`;
  }

  function showEmptyState(content) {
    elements.empty.innerHTML = emptyStateHtml(content);
    elements.empty.hidden = false;
  }

  function hideEmptyState() { elements.empty.hidden = true; }

  const listingPhoto = item => safePhoto(displayPostPhotos(item, 'listings')[0] || DEFAULT_PHOTO);

  function listingCard(item) {
    const sold = item.status === 'sold';
    return `<article class="item-card${sold ? ' is-sold' : ''}" role="link" tabindex="0" data-detail-resource="listings" data-detail-id="${escapeHtml(item.id)}">
      <div class="item-media">
        <img class="item-photo" src="${escapeHtml(listingPhoto(item))}" alt="${escapeHtml(item.name)}">
        <span class="price-tag">${money(item.price)}</span>
        ${sold ? '<span class="sold-ribbon">Sold</span>' : ''}
      </div>
      <div class="item-body">
        <h2>${highlightSearch(item.name)}</h2>
        <div class="badges"><span class="badge category-${cssSlug(item.category)}"><span aria-hidden="true">${CATEGORY_ICONS[item.category] ?? '📦'}</span> ${highlightSearch(categoryLabel(item))}</span><span class="badge condition">${escapeHtml(item.condition)}</span>${item.reserved ? '<span class="badge">Reserved</span>' : ''}</div>
        <p class="description">${highlightSearch(item.description)}</p>
        ${item.weight_lb != null ? `<p>Estimated weight: ${escapeHtml(item.weight_lb)} lb</p>` : ''}
        <p class="location"><span aria-hidden="true">📍</span> ${highlightSearch(item.location)}</p>
        ${personLine(item.owner, 'Seller')}
      </div>
    </article>`;
  }

  function routeHtml(fromLocation, toLocation) {
    return `<ol class="route">
      <li><span class="route-label">Pickup</span>${escapeHtml(fromLocation)}</li>
      <li><span class="route-label">Drop-off</span>${escapeHtml(toLocation)}</li>
    </ol>`;
  }

  function helpCard(post) {
    const photo = displayPostPhotos(post, 'help')[0];
    const respondButton = canRespondToPost(post, state.user)
      ? `<button class="button primary" data-action="respond" data-resource="help" data-id="${escapeHtml(post.id)}">Respond</button>`
      : '';
    return `<article class="help-card${photo ? ' has-photo' : ''}" role="link" tabindex="0" data-detail-resource="help" data-detail-id="${escapeHtml(post.id)}">
      <div class="help-main">
        <div class="help-header">
          <div><h2>${escapeHtml(post.title)}</h2><span class="badge">${escapeHtml(post.type)}</span></div>
        </div>
        ${routeHtml(post.from_location, post.to_location)}
        <p class="help-details">${escapeHtml(post.details)}</p>
        ${estimateDetails(post)}
        ${personLine(post.owner, 'Posted by')}
      </div>
      ${photo ? `<img class="help-photo" src="${escapeHtml(safePhoto(photo))}" alt="${escapeHtml(post.title)}">` : ''}
      <aside class="help-side">
        <span class="offer">${money(post.offer)}</span>
        <span class="offer-label">cash offer</span>
        <span class="when">${iconLabel('📅', dateTime(post.date, post.time))}</span>
        ${respondButton}
      </aside>
    </article>`;
  }

  function actionButtons(resource, id, statusAction = null) {
    return `<div class="post-actions">
      <button class="small-button" data-action="edit" data-resource="${resource}" data-id="${escapeHtml(id)}">Edit</button>
      ${statusAction ? `<button class="small-button" data-action="${statusAction.action}" data-resource="${resource}" data-id="${escapeHtml(id)}">${statusAction.label}</button>` : ''}
      <button class="small-button danger-link" data-action="delete" data-resource="${resource}" data-id="${escapeHtml(id)}">Remove</button>
    </div>`;
  }

  function myListingRow(item) {
    return `<article class="post-row with-thumb">
      <img class="row-thumb" src="${escapeHtml(listingPhoto(item))}" alt="">
      <div class="row-body">
        <div class="card-line"><h3>${escapeHtml(item.name)}</h3><strong class="row-price">${money(item.price)}</strong></div>
        <div class="badges">${statusBadge(item.status)}${item.reserved ? '<span class="badge">Reserved</span>' : ''}${categoryBadge(item)}<span class="badge condition">${escapeHtml(item.condition)}</span></div>
        ${actionButtons('listings', item.id, item.status === 'sold' || item.reserved ? null : { action: 'sold', label: 'Mark sold' })}
      </div>
    </article>`;
  }

  function myHelpRow(item) {
    return `<article class="post-row with-thumb">
      <div class="row-body">
        <div class="card-line"><h3>${escapeHtml(item.title)}</h3><strong class="row-price">${money(item.offer)}</strong></div>
        <div class="badges">${statusBadge(item.status)}<span class="badge">${iconLabel('📅', dateTime(item.date, item.time))}</span></div>
        <p class="meta">${escapeHtml(item.from_location)} → ${escapeHtml(item.to_location)}</p>
        ${actionButtons('help', item.id, item.status === 'closed' ? null : { action: 'close', label: 'Mark closed' })}
      </div>
    </article>`;
  }

  const emptyListHtml = (text, formType, label) => `<div class="empty-inline"><p>${escapeHtml(text)}</p><button class="small-button" data-open-form="${formType}">${escapeHtml(label)}</button></div>`;

  function estimateDetails(post) {
    const details = [];
    if (post.weight_lb != null) details.push(`Estimated weight: ${escapeHtml(post.weight_lb)} lb`);
    if (post.duration_minutes != null) details.push(`Estimated time: ${escapeHtml(post.duration_minutes)} min`);
    return details.length ? `<p>${details.join(' · ')}</p>` : '';
  }

  function marketplaceItems() {
    const items = filterListings(state.listings, { query: elements.search.value, category: elements.category.value, condition: elements.condition.value });
    const filtered = filterByRanges(items, [
      { field: 'weight_lb', min: $('#listing-min-weight').value, max: $('#listing-max-weight').value }
    ]);
    return sortByEstimate(filterByPresets(filterByPresets(filtered, 'price', selectedPresets('listing-price-preset')), 'weight_lb', selectedPresets('listing-weight-preset')), 'price', $('#price-sort').value);
  }

  function selectedPresets(name) {
    return $$(`input[name="${name}"]:checked`).map(input => {
      const [min, max] = input.value.split(':');
      return { min, max };
    });
  }

  function renderMarketplace() {
    const items = marketplaceItems();
    elements.listingGrid.innerHTML = items.map(listingCard).join('');
    itemMap?.update(items);
    if (items.length > 0) hideEmptyState();
    else if (state.listings.length > 0) showEmptyState({ icon: '🔍', title: 'No items match your search', text: 'Try a different word, or clear the filters to see everything.', action: { label: 'Clear filters', attribute: 'data-clear-filters' } });
    else showEmptyState({ icon: '🛋️', title: 'No items for sale yet', text: 'Be the first to list something you no longer need.', action: { label: 'List an item', attribute: 'data-open-form="listing"' } });
  }

  function clearFilters() {
    elements.search.value = ''; elements.category.value = 'all'; elements.condition.value = 'all';
    ['listing-min-weight', 'listing-max-weight'].forEach(id => { $(`#${id}`).value = ''; });
    $$('#marketplace-view input[type="checkbox"]').forEach(input => { input.checked = false; });
    $('#price-sort').value = 'newest';
    renderMarketplace();
  }

  function renderHelp() {
    let helpPosts = filterByRanges(filterHelpPosts(openHelpPosts(state.help_posts), $('#help-search').value, $('#help-type-filter').value), [
      { field: 'offer', min: $('#help-min-offer').value, max: $('#help-max-offer').value },
      { field: 'weight_lb', min: $('#help-min-weight').value, max: $('#help-max-weight').value },
      { field: 'duration_minutes', min: $('#help-min-time').value, max: $('#help-max-time').value }
    ]);
    for (const [field, name] of [['offer', 'help-offer-preset'], ['weight_lb', 'help-weight-preset'], ['duration_minutes', 'help-time-preset']]) {
      helpPosts = filterByPresets(helpPosts, field, selectedPresets(name));
    }
    helpPosts = sortByEstimate(helpPosts, 'duration_minutes', $('#help-sort').value);
    elements.helpList.innerHTML = helpPosts.map(helpCard).join('');
    if (helpPosts.length > 0) hideEmptyState();
    else showEmptyState({ icon: '🚚', title: 'No matching help requests', text: 'Try changing your filters or post a request.', action: { label: 'Post moving help', attribute: 'data-open-form="help"' } });
  }

  const summaryTile = (icon, count, label) => `<div class="summary-tile"><span class="summary-icon" aria-hidden="true">${icon}</span><div><strong>${count}</strong><span>${label}</span></div></div>`;

  function renderMine() {
    const allListings = postsOwnedBy(state.listings, state.user.id);
    const listings = allListings.filter(item => item.status !== 'sold');
    const help = postsOwnedBy(state.help_posts, state.user.id);
    const sold = allListings.filter(item => item.status === 'sold').length;
    elements.summary.innerHTML = summaryTile('🏷️', listings.length, 'Listings') + summaryTile('✅', sold, 'Sold') + summaryTile('🚚', help.length, 'Help posts');
    elements.myListings.innerHTML = listings.map(myListingRow).join('') || emptyListHtml('You have not listed anything yet.', 'listing', 'List an item');
    elements.myHelp.innerHTML = help.map(myHelpRow).join('') || emptyListHtml('You have not asked for help yet.', 'help', 'Post moving help');
    $('#reservation-list').innerHTML = state.reservations.map(reservationRow).join('') || '<p>No reservations yet.</p>';
    hideEmptyState();
  }

  function reservationRow(reservation) {
    const seller = reservation.seller_id === state.user.id;
    const active = reservation.status === 'active';
    const actions = active ? `${seller ? `<button type="button" class="small-button" data-reservation-id="${escapeHtml(reservation.id)}" data-reservation-action="complete">Transaction completed</button>` : ''}<button type="button" class="small-button" data-reservation-id="${escapeHtml(reservation.id)}" data-reservation-action="cancel">Cancel reservation</button>` : '';
    const rate = !seller && reservation.status === 'completed' && reservation.seller_rating == null
      ? `<p>Rate the seller:</p><div class="rating-stars" role="group" aria-label="Rate seller">${[1, 2, 3, 4, 5].map(stars => `<button type="button" data-seller-rating="${stars}" data-reservation-id="${escapeHtml(reservation.id)}" aria-label="Rate ${stars} out of 5 stars">★</button>`).join('')}</div>` : '';
    const rating = !seller && reservation.seller_rating != null ? `<p>Your rating: ${escapeHtml(reservation.seller_rating)} / 5 stars</p>` : '';
    return `<article class="post-row"><strong>${escapeHtml(reservation.listing_name)}</strong><p>${seller ? 'Buyer' : 'Seller'}: ${escapeHtml(seller ? reservation.buyer_name : reservation.seller_name)} · ${escapeHtml(reservation.status)}</p><div class="post-actions">${actions}</div>${rate}${rating}</article>`;
  }

  function conversationRow(conversation) {
    const active = conversation.id === state.activeConversationId ? ' active' : '';
    return `<div class="post-row conversation-row${active}">
      <button type="button" class="profile-link" data-profile-id="${escapeHtml(conversation.other_user?.id ?? '')}" aria-label="View ${escapeHtml(conversation.other_user?.name ?? 'student')} profile">${avatar(conversation.other_user)}</button>
      <button type="button" class="conversation-open" data-conversation="${escapeHtml(conversation.id)}"><span class="conversation-text">
        <strong>${escapeHtml(conversation.post_title)}</strong>
        <span class="meta preview">${escapeHtml(lastMessagePreview(conversation))}</span>
      </span></button>
      <button type="button" class="small-button" data-profile-id="${escapeHtml(conversation.other_user?.id ?? '')}">${escapeHtml(conversation.other_user?.name ?? 'Unknown student')}</button>
    </div>`;
  }

  function messageBubble(message, conversation) {
    const mine = message.sender_id === state.user.id ? ' mine' : '';
    const sender = messageSenderName(message, conversation, state.user.id);
    return `<div class="message${mine}"><p class="meta">${escapeHtml(sender)} · ${messageTime(message.created_at)}</p><p>${escapeHtml(message.body)}</p></div>`;
  }

  function renderActiveConversation() {
    const conversation = state.conversations.find(item => item.id === state.activeConversationId);
    elements.conversationPanel.hidden = !conversation;
    if (!conversation) return;
    elements.conversationHeading.innerHTML = `<h2>${escapeHtml(conversation.post_title)}</h2>${personLine(conversation.other_user, 'Chatting with')}`;
    const ratingArea = $('#mover-rating');
    if (conversation.can_rate_mover) {
      ratingArea.innerHTML = `<p>Rate this responder after your completed request:</p><div class="rating-stars" role="group" aria-label="Rate mover">${[1, 2, 3, 4, 5].map(stars => `<button type="button" data-rate-stars="${stars}" aria-label="Rate ${stars} out of 5 stars">★</button>`).join('')}</div>`;
    } else if (conversation.mover_rating != null && state.user.id === conversation.owner_id) {
      ratingArea.textContent = `Your rating: ${conversation.mover_rating} / 5 stars`;
    } else ratingArea.textContent = '';
    elements.messageList.innerHTML = conversation.messages.map(message => messageBubble(message, conversation)).join('');
    elements.messageList.scrollTop = elements.messageList.scrollHeight;
    if (elements.locationsForm.contains(document.activeElement)) return;
    elements.locationsForm.elements.pickup_location.value = conversation.pickup_location;
    elements.locationsForm.elements.dropoff_location.value = conversation.dropoff_location;
    const isPostOwner = state.user?.id === conversation.owner_id;
    elements.locationsForm.elements.pickup_location.readOnly = !isPostOwner;
    elements.locationsForm.elements.dropoff_location.readOnly = !isPostOwner;
    $('button[type="submit"]', elements.locationsForm).hidden = !isPostOwner;
    $('#locations-owner-note').hidden = isPostOwner;
  }

  function renderMessages() {
    elements.conversationList.innerHTML = state.conversations.map(conversationRow).join('')
      || '<div class="empty-inline"><p>💬 No conversations yet. Respond to a listing or help post to start one.</p></div>';
    renderActiveConversation();
    hideEmptyState();
  }

  function renderProfile() {
    const form = elements.profileForm;
    const rating = state.user.mover_rating == null ? 'No mover ratings yet' : `★ ${Number(state.user.mover_rating).toFixed(1)} / 5 (${state.user.mover_rating_count} ratings)`;
    elements.profileStatus.innerHTML = `<div class="profile-header">${avatar(state.user)}<div><strong>${escapeHtml(state.user.name)}</strong> ${verificationBadge(state.user)}<p class="meta">${escapeHtml(state.user.email)}</p><p>Mover: ${escapeHtml(rating)}</p><p>${sellerRatingText(state.user)}</p>${state.user.verified ? '' : '<p class="meta">Verify your email using the link we send when you sign in.</p>'}</div></div>`;
    ['name', 'residence', 'bio'].forEach(field => { form.elements[field].value = state.user[field]; });
    elements.profileListings.innerHTML = profileListingsHtml(state.user.id);
    hideEmptyState();
  }

  function sellerRatingText(user) {
    return user.seller_rating == null ? 'No seller ratings yet' : `Seller: ★ ${Number(user.seller_rating).toFixed(1)} / 5 (${Number(user.seller_rating_count)} ratings)`;
  }

  function profileListingsHtml(userId) {
    const listings = postsOwnedBy(state.listings, userId);
    const rows = items => items.map(item => `<article class="post-row" role="link" tabindex="0" data-detail-resource="listings" data-detail-id="${escapeHtml(item.id)}"><strong>${escapeHtml(item.name)}</strong> · ${money(item.price)} ${statusBadge(item.status)}</article>`).join('') || '<p>None yet.</p>';
    return `<h2>Current listings</h2>${rows(listings.filter(item => item.status !== 'sold'))}<h2>Sold history</h2>${rows(listings.filter(item => item.status === 'sold'))}`;
  }

  async function openUserProfile(userId) {
    if (!userId) return;
    try {
      const user = await request('profile', { id: userId });
      const rating = user.mover_rating == null ? 'No mover ratings yet' : `★ ${Number(user.mover_rating).toFixed(1)} / 5 (${user.mover_rating_count} ratings)`;
      elements.profileContent.innerHTML = `${personLine(user, 'Student')}<p>Mover: ${escapeHtml(rating)}</p><p>${escapeHtml(sellerRatingText(user))}</p>${user.residence ? `<p>${escapeHtml(user.residence)}</p>` : ''}${user.bio ? `<p>${escapeHtml(user.bio)}</p>` : ''}${profileListingsHtml(user.id)}`;
      if (elements.detailDialog.open) elements.detailDialog.close();
      if (!elements.profileDialog.open) elements.profileDialog.showModal();
    } catch (error) { showToast(error.message, true); }
  }

  function renderAccount() {
    const signedIn = Boolean(state.user);
    elements.signIn.hidden = signedIn; elements.signOut.hidden = !signedIn; elements.accountName.hidden = !signedIn;
    elements.accountName.textContent = state.user?.name ?? '';
    const reminder = verificationReminder(state.user);
    elements.verificationMessage.textContent = reminder;
    elements.verificationBanner.hidden = !reminder;
  }

  function renderAll() {
    if (state.view === 'marketplace') renderMarketplace();
    if (state.view === 'help') renderHelp();
    if (state.view === 'mine') renderMine();
    if (state.view === 'messages') renderMessages();
    if (state.view === 'profile') renderProfile();
  }

  function setView(view) {
    if (SIGNED_IN_VIEWS.includes(view) && !state.user) { openAuth(); return; }
    state.view = view;
    $$('.view-panel').forEach(panel => panel.hidden = panel.id !== `${view}-view`);
    $$('.nav-button').forEach(button => button.classList.toggle('active', button.dataset.view === view));
    const heading = VIEW_HEADINGS[view];
    elements.title.textContent = heading.title;
    renderAll();
    if (view === 'profile') {
      request('profile', { id: state.user.id }).then(profile => {
        if (state.user?.id !== profile.id) return;
        state.user = { ...state.user, mover_rating: profile.mover_rating, mover_rating_count: profile.mover_rating_count, seller_rating: profile.seller_rating, seller_rating_count: profile.seller_rating_count };
        if (state.view === 'profile') renderProfile();
      }).catch(error => showToast(error.message, true));
    }
    if (view === 'mine') refreshReservations().catch(error => showToast(error.message, true));
  }

  function openForm(type, item = null) {
    if (!state.user) { openAuth(); return; }
    const listing = type === 'listing';
    elements.listingForm.hidden = !listing; elements.helpForm.hidden = listing;
    elements.formTitle.textContent = item ? (listing ? 'Edit listing' : 'Edit help post') : (listing ? 'List an item' : 'Post moving help');
    const form = listing ? elements.listingForm : elements.helpForm;
    fillPostForm(form, item);
    if (listing) {
      listingPicker?.destroy(); listingPicker = null;
      $('#listing-pin-panel').open = false;
      listingPoint = item?.map_points ? pointsForPost(item, 'listings').pickup : null;
      $('#listing-pin-status').textContent = listingPoint ? 'Pickup selected.' : 'Click the map to select pickup.';
      state.photos = [...(item?.photos || [])]; renderPhotoPreview();
      $('#listing-submit').textContent = item ? 'Save changes' : 'Publish listing';
    } else {
      helpPhotos = [...(item?.photos || [])];
      renderHelpPhoto();
      helpPicker?.destroy();
      const points = item?.map_points ? pointsForPost(item, 'help') : { pickup: null, dropoff: null };
      helpPoints = points;
      $('#help-submit').textContent = item ? 'Save changes' : 'Post request';
      updateScheduleLimits();
    }
    if (listing) toggleCategoryDetail();
    elements.dialog.showModal();
    if (!listing) {
      helpPicker = createRoutePicker($('#help-pin-map'), helpPoints, updateHelpPoints);
      if (!helpPicker) $('#help-pin-status').textContent = 'The map could not load. Check your internet connection and reload the page.';
      else requestAnimationFrame(() => helpPicker.refresh());
    }
  }

  function closeDialog() { elements.dialog.close(); }

  // Add a red asterisk after the label text of every required field.
  function markRequiredFields() {
    $$('.post-form label').forEach(label => {
      if (!label.querySelector('[required]') || label.querySelector('.required-mark')) return;
      const text = label.firstChild;
      const wrapper = document.createElement('span');
      const mark = document.createElement('span');
      mark.className = 'required-mark'; mark.setAttribute('aria-hidden', 'true'); mark.textContent = '*';
      text.replaceWith(wrapper); wrapper.append(text, mark);
    });
  }

  // Show a free-text category box only when "Other" is chosen, and require it then.
  function toggleCategoryDetail() {
    const isOther = elements.listingForm.elements.category.value === 'Other';
    const input = elements.listingForm.elements.category_detail;
    elements.categoryDetailField.hidden = !isOther;
    input.required = isOther;
    if (!isOther) input.value = '';
  }

  // Block past dates, and past times when the chosen date is today.
  function updateScheduleLimits() {
    const { date, time } = elements.helpForm.elements;
    const now = new Date();
    const today = localDateString(now);
    date.min = today;
    time.min = date.value === today ? localTimeString(now) : '';
    time.setCustomValidity(isPastSchedule(date.value, time.value, now) ? 'Choose a time later than now.' : '');
  }

  function setAuthMode(mode) {
    const registering = mode === 'register';
    elements.loginForm.hidden = registering; elements.registerForm.hidden = !registering;
    elements.authTitle.textContent = registering ? 'Create your account' : 'Sign in';
  }

  function openAuth() {
    setAuthMode('login'); elements.loginForm.reset(); elements.registerForm.reset();
    elements.authDialog.showModal();
  }

  async function completeSignIn(user, message) {
    state.user = user;
    await Promise.all([loadConversations(), loadReservations()]);
    elements.authDialog.close(); renderAccount(); renderAll(); showToast(message);
    if (!elements.verificationBanner.hidden) window.scrollTo(0, 0);
  }

  async function resendVerification() {
    if (!state.user || state.user.verified || elements.resendVerification.disabled) return;
    elements.resendVerification.disabled = true;
    elements.resendVerification.textContent = 'Sending…';
    try {
      const userId = state.user.id;
      const user = await request('auth', { method: 'POST', action: 'resend-verification' });
      if (state.user?.id !== userId) return;
      state.user = user;
      renderAccount(); renderAll();
    } catch (error) { showToast(error.message, true); }
    finally {
      elements.resendVerification.disabled = false;
      elements.resendVerification.textContent = 'Resend verification email';
    }
  }

  async function submitLogin(event) {
    event.preventDefault();
    try {
      const user = await request('auth', { method: 'POST', action: 'login', data: formObject(elements.loginForm) });
      await completeSignIn(user, `Welcome back, ${user.name}.`);
    } catch (error) { showToast(error.message, true); }
  }

  async function submitRegistration(event) {
    event.preventDefault();
    try {
      const user = await request('auth', { method: 'POST', action: 'register', data: formObject(elements.registerForm) });
      await completeSignIn(user, 'Your account is ready.');
    } catch (error) { showToast(error.message, true); }
  }

  async function signOut() {
    try {
      await request('auth', { method: 'POST', action: 'logout' });
      state.user = null; state.conversations = []; state.reservations = []; state.activeConversationId = '';
      renderAccount(); setView('marketplace'); showToast('You are signed out.');
    } catch (error) { showToast(error.message, true); }
  }

  async function submitProfile(event) {
    event.preventDefault();
    try {
      const data = formObject(elements.profileForm);
      const file = $('#profile-avatar').files[0];
      if (file) data.avatar = await readImage(file);
      state.user = await request('profile', { method: 'PUT', data });
      $('#profile-avatar').value = '';
      [state.listings, state.help_posts] = await Promise.all([request('listings'), request('help')]);
      renderAccount(); renderAll(); showToast('Profile saved.');
    } catch (error) { showToast(error.message, true); }
  }

  function openListingDetails(item) {
    const seller = item.owner;
    const listingPhotos = displayPostPhotos(item, 'listings');
    const photos = (listingPhotos.length ? listingPhotos : [DEFAULT_PHOTO])
      .map(photo => `<img src="${escapeHtml(safePhoto(photo))}" alt="${escapeHtml(item.name)}">`).join('');
    elements.detailTitle.textContent = item.name;
    elements.detailBody.innerHTML = `<div class="detail-photos">${photos}</div>
      <div class="card-line"><div class="badges">${categoryBadge(item)}<span class="badge condition">${escapeHtml(item.condition)}</span>${statusBadge(item.status)}${item.reserved ? '<span class="badge">Reserved</span>' : ''}</div><span class="price">${money(item.price)}</span></div>
      <p class="detail-description">${escapeHtml(item.description)}</p>
      ${estimateDetails(item)}
      <p class="location">${iconLabel('📍', `Pickup at ${item.location}`)}</p>
      <div class="seller-card">${personLine(seller, 'Seller')}
        ${seller?.residence ? `<p class="meta">🏠 Lives at ${escapeHtml(seller.residence)}</p>` : ''}
        ${seller?.bio ? `<p>${escapeHtml(seller.bio)}</p>` : ''}
      </div>
      ${publishedMapMarkup()}
      ${canRespondToPost(item, state.user) ? `<div class="form-actions"><button class="button secondary" data-action="respond" data-resource="listings" data-id="${escapeHtml(item.id)}">Message seller</button>${!item.reserved ? `<button class="button primary" data-reserve-listing="${escapeHtml(item.id)}">Reserve item</button>` : ''}</div>` : ''}`;
    setupPublishedMap($('.route-map-panel', elements.detailBody), item, 'listings');
    elements.detailDialog.showModal();
  }

  function publishedMapMarkup() {
    return `<details class="route-map-panel"><summary>View locations on map</summary>
      <div class="route-map" aria-label="Interactive distance map"></div>
      <p class="route-map-status" role="status" aria-live="polite">Loading map…</p></details>`;
  }

  function pointsForPost(post, resource) {
    if (post.map_points) {
      const points = post.map_points;
      const pickup = points.pickup_lat == null || points.pickup_lng == null ? null : { lat: Number(points.pickup_lat), lng: Number(points.pickup_lng) };
      const dropoff = points.dropoff_lat == null || points.dropoff_lng == null ? null : { lat: Number(points.dropoff_lat), lng: Number(points.dropoff_lng) };
      return { pickup, dropoff };
    }
    return {
      pickup: sampleLocationPoint(resource === 'listings' ? post.location : post.from_location),
      dropoff: resource === 'help' ? sampleLocationPoint(post.to_location) : null
    };
  }

  function setupPublishedMap(panel, post, resource) {
    panel.addEventListener('toggle', () => {
      if (!panel.open) return;
      if (!routeMaps.has(panel)) {
        const map = createPublishedMap(panel, pointsForPost(post, resource));
        if (map) routeMaps.set(panel, map);
      }
      requestAnimationFrame(() => routeMaps.get(panel)?.refresh());
    });
  }

  function openHelpDetails(post) {
    elements.detailTitle.textContent = post.title;
    const image = displayPostPhotos(post, 'help')[0];
    const photo = image ? `<div class="detail-photos"><img src="${escapeHtml(safePhoto(image))}" alt="${escapeHtml(post.title)}"></div>` : '';
    elements.detailBody.innerHTML = `${photo}<div class="badges"><span class="badge">${escapeHtml(post.type)}</span>${statusBadge(post.status)}</div>
      ${routeHtml(post.from_location, post.to_location)}<p>${escapeHtml(post.details)}</p>
      ${estimateDetails(post)}
      <p>${escapeHtml(dateTime(post.date, post.time))} · ${money(post.offer)} offer</p>
      ${personLine(post.owner, 'Posted by')}${publishedMapMarkup()}
      ${canRespondToPost(post, state.user) ? `<div class="form-actions"><button class="button primary" data-action="respond" data-resource="help" data-id="${escapeHtml(post.id)}">Respond</button></div>` : ''}`;
    setupPublishedMap($('.route-map-panel', elements.detailBody), post, 'help');
    elements.detailDialog.showModal();
  }

  function openPostDetails(card) {
    const { detailResource, detailId } = card.dataset;
    const post = (detailResource === 'listings' ? state.listings : state.help_posts).find(item => item.id === detailId);
    if (!post) return;
    if (elements.profileDialog.open) elements.profileDialog.close();
    if (detailResource === 'listings') openListingDetails(post);
    else openHelpDetails(post);
  }

  function openResponse(resource, post) {
    if (elements.detailDialog.open) elements.detailDialog.close();
    if (!state.user) { openAuth(); return; }
    const listing = resource === 'listings';
    state.pendingResponse = { post_type: listing ? 'listing' : 'help', post_id: post.id };
    elements.respondTitle.textContent = listing ? `Message about ${post.name}` : `Respond to ${post.title}`;
    elements.respondDropoff.hidden = !listing;
    elements.respondForm.reset();
    elements.respondDialog.showModal();
  }

  async function submitResponse(event) {
    event.preventDefault();
    const { message, dropoff_location } = formObject(elements.respondForm);
    try {
      const conversation = await request('conversations', { method: 'POST', data: { ...state.pendingResponse, body: message, dropoff_location } });
      elements.respondDialog.close();
      showConversation(conversation); showToast('Response sent.');
    } catch (error) { showToast(error.message, true); }
  }

  function showConversation(conversation) {
    state.conversations = saveConversationInList(state.conversations, conversation);
    state.activeConversationId = conversation.id;
    setView('messages');
  }

  async function submitMessage(event) {
    event.preventDefault();
    const { body } = formObject(elements.messageForm);
    try {
      const conversation = await request('conversations', { method: 'POST', id: state.activeConversationId, action: 'message', data: { body } });
      elements.messageForm.reset(); showConversation(conversation);
    } catch (error) { showToast(error.message, true); }
  }

  async function submitLocations(event) {
    event.preventDefault();
    try {
      const conversation = await request('conversations', { method: 'PUT', id: state.activeConversationId, data: formObject(elements.locationsForm) });
      showConversation(conversation); showToast('Locations saved.');
    } catch (error) { showToast(error.message, true); }
  }

  async function refreshConversations() {
    if (state.view !== 'messages' || !state.user) return;
    try {
      await loadConversations(); renderMessages();
    } catch (error) {
      // A refresh already in flight fails harmlessly when the user signs out.
      if (state.user) showToast(error.message, true);
    }
  }

  async function readPhotos(files) {
    const selected = [...files].slice(0, 4 - state.photos.length);
    for (const file of selected) {
      try { state.photos.push(await readImage(file)); }
      catch (error) { showToast(error.message, true); }
    }
    renderPhotoPreview();
  }

  async function readImage(file) {
    if (file.size > 1024 * 1024) throw new Error(`${file.name} is larger than 1 MB.`);
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) throw new Error(`${file.name} is not a supported image.`);
    const image = await createImageBitmap(file);
    const validSize = image.width >= 200 && image.height >= 200;
    image.close();
    if (!validSize) throw new Error('Images must be at least 200 × 200 pixels.');
    return new Promise((resolve, reject) => { const reader = new FileReader(); reader.onload = () => resolve(reader.result); reader.onerror = () => reject(new Error('Could not read the image.')); reader.readAsDataURL(file); });
  }

  function renderPhotoPreview() {
    elements.photoPreview.innerHTML = state.photos.map((photo, index) => `<span><img class="preview-photo" src="${escapeHtml(safePhoto(photo))}" alt="Selected photo ${index + 1}"><button type="button" class="small-button" data-remove-photo="${index}" aria-label="Remove photo ${index + 1}">Remove</button></span>`).join('');
  }

  function renderHelpPhoto() {
    $('#help-photo-preview').innerHTML = helpPhotos.length ? `<span><img class="preview-photo" src="${escapeHtml(safePhoto(helpPhotos[0]))}" alt="Selected item photo"><button type="button" class="small-button" id="remove-help-photo">Remove</button></span>` : '';
  }

  function updateHelpPoints(points, selected) {
    helpPoints = points;
    const status = `${points.pickup ? 'Pickup selected.' : 'Pickup not selected.'} ${points.dropoff ? 'Drop-off selected.' : 'Drop-off not selected.'} Click the map to set ${selected === 'pickup' ? 'pickup' : 'drop-off'}.`;
    $('#help-pin-status').textContent = status;
  }

  function formObject(form) { return Object.fromEntries(new FormData(form).entries()); }

  async function submitListing(event) {
    event.preventDefault();
    const data = formObject(elements.listingForm); delete data.id; delete data.photos;
    if (data.category !== 'Other') delete data.category_detail;
    data.price = Number(data.price); data.photos = state.photos;
    if (listingPoint) data.map_points = { pickup_lat: listingPoint.lat, pickup_lng: listingPoint.lng };
    const id = elements.listingForm.elements.id.value;
    try {
      const saved = await request('listings', { method: id ? 'PUT' : 'POST', id, data });
      updateStateRecord('listings', saved, id);
      closeDialog(); renderAll(); showToast(id ? 'Listing updated.' : 'Listing published.');
    } catch (error) { showToast(error.message, true); }
  }

  async function submitHelp(event) {
    event.preventDefault();
    // Time keeps moving while the form is open, so check again right before saving.
    updateScheduleLimits();
    if (!elements.helpForm.reportValidity()) return;
    if (!helpPoints.pickup || !helpPoints.dropoff) {
      showToast('Select both pickup and drop-off positions on the map.', true);
      return;
    }
    const data = formObject(elements.helpForm); const id = data.id; delete data.id; data.offer = Number(data.offer);
    data.photos = helpPhotos;
    data.map_points = { pickup_lat: helpPoints.pickup.lat, pickup_lng: helpPoints.pickup.lng, dropoff_lat: helpPoints.dropoff.lat, dropoff_lng: helpPoints.dropoff.lng };
    try {
      const saved = await request('help', { method: id ? 'PUT' : 'POST', id, data });
      updateStateRecord('help_posts', saved, id);
      closeDialog(); renderAll(); showToast(id ? 'Help post updated.' : 'Help request posted.');
    } catch (error) { showToast(error.message, true); }
  }

  function updateStateRecord(key, saved, id) {
    state[key] = savePostInCollection(state[key], saved, id);
  }

  function handlePostAction(button) {
    const { action, resource, id } = button.dataset;
    const key = resource === 'listings' ? 'listings' : 'help_posts';
    const item = state[key].find(record => record.id === id);
    if (!item) return;
    if (action === 'edit') openForm(resource === 'listings' ? 'listing' : 'help', item);
    if (action === 'delete') { state.pendingDelete = { resource, key, id }; elements.confirmOverlay.hidden = false; }
    if (action === 'sold') markSold(id);
    if (action === 'close') closeHelpRequest(id);
    if (action === 'details') openListingDetails(item);
    if (action === 'respond') openResponse(resource, item);
  }

  async function markSold(id) {
    try {
      const saved = await request('listings', { method: 'POST', id, action: 'sell' });
      updateStateRecord('listings', saved, id);
      renderAll(); showToast('Listing marked as sold.');
    } catch (error) { showToast(error.message, true); }
  }

  async function closeHelpRequest(id) {
    try {
      const saved = await request('help', { method: 'POST', id, action: 'close' });
      updateStateRecord('help_posts', saved, id);
      renderAll(); showToast('Help post closed.');
    } catch (error) { showToast(error.message, true); }
  }

  async function confirmDelete() {
    if (!state.pendingDelete) return;
    const { resource, key, id } = state.pendingDelete;
    try {
      await request(resource, { method: 'DELETE', id });
      state[key] = state[key].filter(item => item.id !== id);
      state.pendingDelete = null; elements.confirmOverlay.hidden = true; renderAll(); showToast('Post removed.');
    } catch (error) { showToast(error.message, true); }
  }

  let toastTimer;
  function showToast(message, error = false) {
    // Modal dialogs sit in the browser's top layer, above normal page content.
    const activeDialog = $$('dialog:modal').at(-1);
    (activeDialog || document.body).append(elements.toast);
    clearTimeout(toastTimer); elements.toast.textContent = message; elements.toast.className = `toast show${error ? ' error' : ''}`;
    toastTimer = setTimeout(() => { elements.toast.className = 'toast'; }, 3000);
  }

  document.addEventListener('click', event => {
    const reservationButton = event.target.closest('[data-reserve-listing], [data-reservation-action], [data-seller-rating]');
    if (reservationButton) {
      if (!state.user) { if (elements.detailDialog.open) elements.detailDialog.close(); openAuth(); return; }
      if (reservationButton.disabled) return;
      reservationButton.disabled = true;
      const { reserveListing, reservationId, reservationAction, sellerRating } = reservationButton.dataset;
      const options = reserveListing
        ? { method: 'POST', data: { listing_id: reserveListing } }
        : { method: 'POST', id: reservationId, action: sellerRating ? 'rate' : reservationAction, ...(sellerRating ? { data: { stars: Number(sellerRating) } } : {}) };
      request('reservations', options).then(async () => {
        if (reserveListing && elements.detailDialog.open) elements.detailDialog.close();
        await refreshReservations();
        renderAll();
        showToast(reserveListing ? 'Item reserved. View it in My posts.' : sellerRating ? 'Seller rating saved.' : reservationAction === 'complete' ? 'Transaction completed.' : 'Reservation cancelled.');
      }).catch(error => { reservationButton.disabled = false; showToast(error.message, true); });
      return;
    }
    const rating = event.target.closest('[data-rate-stars]');
    if (rating) {
      rating.disabled = true;
      request('conversations', { method: 'POST', id: state.activeConversationId, action: 'rate', data: { stars: Number(rating.dataset.rateStars) } })
        .then(conversation => { state.conversations = saveConversationInList(state.conversations, conversation); renderMessages(); showToast('Rating saved.'); })
        .catch(error => { rating.disabled = false; showToast(error.message, true); });
      return;
    }
    const profile = event.target.closest('[data-profile-id]');
    if (profile) { openUserProfile(profile.dataset.profileId); return; }
    const view = event.target.closest('[data-view]'); if (view) setView(view.dataset.view);
    const opener = event.target.closest('[data-open-form]'); if (opener) openForm(opener.dataset.openForm);
    const closer = event.target.closest('[data-close-dialog]'); if (closer) closer.closest('dialog').close();
    const authMode = event.target.closest('[data-auth-mode]'); if (authMode) setAuthMode(authMode.dataset.authMode);
    const conversation = event.target.closest('[data-conversation]');
    if (conversation) { state.activeConversationId = conversation.dataset.conversation; renderMessages(); }
    const action = event.target.closest('[data-action]'); if (action) handlePostAction(action);
    if (action) return;
    const detailCard = event.target.closest('[data-detail-id]');
    if (detailCard) openPostDetails(detailCard);
    if (event.target.closest('[data-clear-filters]')) clearFilters();
    const removePhoto = event.target.closest('[data-remove-photo]');
    if (removePhoto) { state.photos.splice(Number(removePhoto.dataset.removePhoto), 1); renderPhotoPreview(); }
    if (event.target.closest('#remove-help-photo')) { helpPhotos = []; $('#help-photo').value = ''; renderHelpPhoto(); }
  });
  document.addEventListener('keydown', event => {
    const card = event.target.closest('[data-detail-id]');
    if (card && event.target === card && (event.key === 'Enter' || event.key === ' ')) {
      event.preventDefault();
      openPostDetails(card);
    }
  });
  elements.search.addEventListener('input', renderMarketplace);
  elements.category.addEventListener('change', renderMarketplace);
  elements.condition.addEventListener('change', renderMarketplace);
  ['price-sort', 'listing-min-weight', 'listing-max-weight'].forEach(id => $(`#${id}`).addEventListener('input', renderMarketplace));
  ['help-search', 'help-type-filter', 'help-sort', 'help-min-offer', 'help-max-offer', 'help-min-weight', 'help-max-weight', 'help-min-time', 'help-max-time'].forEach(id => $(`#${id}`).addEventListener('input', renderHelp));
  $$('#marketplace-view input[type="checkbox"]').forEach(input => input.addEventListener('change', renderMarketplace));
  $$('#help-view input[type="checkbox"]').forEach(input => input.addEventListener('change', renderHelp));
  $('#clear-help-filters').addEventListener('click', () => {
    ['help-search', 'help-min-offer', 'help-max-offer', 'help-min-weight', 'help-max-weight', 'help-min-time', 'help-max-time'].forEach(id => { $(`#${id}`).value = ''; });
    $('#help-type-filter').value = 'all'; $('#help-sort').value = 'newest';
    $$('#help-view input[type="checkbox"]').forEach(input => { input.checked = false; });
    renderHelp();
  });
  $('#marketplace-map-panel').addEventListener('toggle', event => {
    if (!event.target.open) return;
    if (!itemMap) itemMap = createItemMap($('#marketplace-map'), marketplaceItems());
    if (!itemMap) $('#marketplace-map-status').textContent = 'The map could not load.';
    else requestAnimationFrame(() => itemMap.refresh());
  });
  $('#listing-pin-panel').addEventListener('toggle', event => {
    if (!event.target.open) return;
    if (!listingPicker) listingPicker = createPickupPicker($('#listing-pin-map'), listingPoint, point => { listingPoint = point; $('#listing-pin-status').textContent = 'Pickup selected.'; });
    if (!listingPicker) $('#listing-pin-status').textContent = 'The map could not load.';
    else requestAnimationFrame(() => listingPicker.refresh());
  });
  elements.photoInput.addEventListener('change', event => readPhotos(event.target.files));
  $('#help-photo').addEventListener('change', async event => {
    const file = event.target.files[0];
    if (!file) return;
    $('#help-submit').disabled = true;
    try { helpPhotos = [await readImage(file)]; renderHelpPhoto(); }
    catch (error) { event.target.value = ''; showToast(error.message, true); }
    finally { $('#help-submit').disabled = false; }
  });
  $('#select-pickup').addEventListener('click', () => helpPicker?.select('pickup'));
  $('#select-dropoff').addEventListener('click', () => helpPicker?.select('dropoff'));
  elements.listingForm.addEventListener('submit', submitListing);
  elements.helpForm.addEventListener('submit', submitHelp);
  elements.listingForm.elements.category.addEventListener('change', toggleCategoryDetail);
  ['date', 'time'].forEach(field => elements.helpForm.elements[field].addEventListener('input', updateScheduleLimits));
  $('#confirm-cancel').addEventListener('click', () => { state.pendingDelete = null; elements.confirmOverlay.hidden = true; });
  $('#confirm-delete').addEventListener('click', confirmDelete);
  elements.loginForm.addEventListener('submit', submitLogin);
  elements.registerForm.addEventListener('submit', submitRegistration);
  elements.profileForm.addEventListener('submit', submitProfile);
  elements.respondForm.addEventListener('submit', submitResponse);
  elements.messageForm.addEventListener('submit', submitMessage);
  elements.messageForm.elements.body.addEventListener('keydown', event => {
    if (shouldSendMessageOnKey(event)) {
      event.preventDefault();
      elements.messageForm.requestSubmit();
    }
  });
  elements.locationsForm.addEventListener('submit', submitLocations);
  elements.signIn.addEventListener('click', openAuth);
  elements.signOut.addEventListener('click', signOut);
  elements.resendVerification.addEventListener('click', resendVerification);
  elements.detailDialog.addEventListener('close', () => {
    const panel = $('.route-map-panel', elements.detailBody);
    if (panel) {
      routeMaps.get(panel)?.destroy();
      routeMaps.delete(panel);
    }
  });
  $$('dialog').forEach(dialog => dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); }));
  setInterval(refreshConversations, CONVERSATION_REFRESH_MS);

  markRequiredFields();
  loadData().catch(error => showToast(error.message, true));
})();
