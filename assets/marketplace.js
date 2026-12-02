// Keep browsing rules independent of the DOM so they can be tested directly.
export function splitSearchMatches(value, query) {
  const text = String(value ?? '');
  const term = query.trim().toLowerCase();
  if (!term) return [{ text, match: false }];
  const chunks = [];
  let start = 0;
  let index;
  while ((index = text.toLowerCase().indexOf(term, start)) !== -1) {
    if (index > start) chunks.push({ text: text.slice(start, index), match: false });
    chunks.push({ text: text.slice(index, index + term.length), match: true });
    start = index + term.length;
  }
  if (start < text.length) chunks.push({ text: text.slice(start), match: false });
  return chunks;
}

export function filterListings(listings, { query = '', category = 'all', condition = 'all' } = {}) {
  const search = query.trim().toLowerCase();
  return listings.filter(item => {
    const matchesText = !search || `${item.name} ${item.description} ${item.location} ${item.category} ${item.category_detail ?? ''}`.toLowerCase().includes(search);
    return item.status !== 'sold' && matchesText && (category === 'all' || item.category === category) && (condition === 'all' || item.condition === condition);
  });
}

export function sortByEstimate(items, field, order) {
  if (order === 'newest') return [...items];
  const direction = order === 'high' || order === 'longest' ? -1 : 1;
  return [...items].sort((a, b) => {
    const aMissing = a[field] == null || a[field] === '';
    const bMissing = b[field] == null || b[field] === '';
    if (aMissing || bMissing) return aMissing === bMissing ? 0 : aMissing ? 1 : -1;
    return (Number(a[field]) - Number(b[field])) * direction;
  });
}

export function filterByRanges(items, ranges) {
  return items.filter(item => ranges.every(({ field, min, max }) => {
    if (min === '' && max === '') return true;
    if (item[field] == null || item[field] === '') return false;
    const value = Number(item[field]);
    return Number.isFinite(value) && (min === '' || value >= Number(min)) && (max === '' || value <= Number(max));
  }));
}

export function filterByPresets(items, field, ranges) {
  if (ranges.length === 0) return [...items];
  return items.filter(item => {
    if (item[field] == null || item[field] === '') return false;
    const value = Number(item[field]);
    return Number.isFinite(value) && ranges.some(({ min, max }) =>
      (min === '' || value >= Number(min)) && (max === '' || value <= Number(max)));
  });
}

export function filterHelpPosts(posts, query, type) {
  const search = query.trim().toLowerCase();
  return posts.filter(post => (type === 'all' || post.type === type) &&
    (!search || `${post.title} ${post.details} ${post.from_location} ${post.to_location}`.toLowerCase().includes(search)));
}

export function savePostInCollection(posts, savedPost, editedPostId = '') {
  if (!editedPostId) return [savedPost, ...posts];
  return posts.map(post => post.id === editedPostId ? savedPost : post);
}

export function postsOwnedBy(posts, userId) {
  return posts.filter(post => post.owner_id === userId);
}

export function canRespondToPost(post, user) {
  return post.owner_id !== user?.id && !['sold', 'closed'].includes(post.status);
}

export function openHelpPosts(helpPosts) {
  return helpPosts.filter(post => post.status !== 'closed');
}

export function messageSenderName(message, conversation, userId) {
  return message.sender_id === userId ? 'You' : conversation.other_user?.name ?? 'Unknown student';
}

export function saveConversationInList(conversations, savedConversation) {
  return [savedConversation, ...conversations.filter(conversation => conversation.id !== savedConversation.id)];
}

export function lastMessagePreview(conversation) {
  return conversation.messages.at(-1)?.body ?? 'No messages yet.';
}

export function shouldSendMessageOnKey(event) {
  return event.key === 'Enter' && !event.shiftKey && !event.isComposing;
}

export function fillPostForm(form, post = null) {
  form.reset();
  // reset() leaves hidden inputs unchanged, and a stale id would turn the next new post into an edit.
  form.elements.id.value = '';
  if (!post) return;
  Object.entries(post).forEach(([field, value]) => {
    if (form.elements[field] && field !== 'photos') form.elements[field].value = value;
  });
}

// Listings filed under "Other" show the seller's own category name when they typed one.
export function categoryLabel(listing) {
  const detail = String(listing.category_detail ?? '').trim();
  return listing.category === 'Other' && detail ? detail : listing.category;
}

const pad = value => String(value).padStart(2, '0');

const sampleListingPhotos = {
  lst_1001: ['assets/mini-fridge.svg', 'assets/sample-photos/mini-fridge.jpg'],
  lst_1002: ['assets/desk.svg', 'assets/sample-photos/desk.jpg'],
  lst_1003: ['assets/chair.svg', 'assets/sample-photos/chair.jpg']
};
const sampleHelpPhotos = {
  hlp_2001: 'assets/sample-photos/moving-desk.jpg',
  hlp_2002: 'assets/sample-photos/moving-fridge.jpg'
};

export function displayPostPhotos(post, resource) {
  const photos = post.photos || [];
  if (resource === 'help' && photos.length === 0 && Object.hasOwn(sampleHelpPhotos, post.id)) {
    return [sampleHelpPhotos[post.id]];
  }
  if (resource === 'listings' && Object.hasOwn(sampleListingPhotos, post.id)) {
    const [illustration, photo] = sampleListingPhotos[post.id];
    return photos.map(source => source === illustration ? photo : source);
  }
  return photos;
}

export function verificationBadge(user) {
  return user?.verified ? '<span class="badge verified">SCU email verified</span>' : '';
}

export function verificationReminder(user) {
  if (!user || user.verified) return '';
  const folderReminder = 'If you don’t see it, check your spam or junk folder.';
  if (user.verification_email === 'unavailable') {
    return 'We couldn’t send a new link. Check your inbox and spam or junk folder for an earlier email, or try resending later.';
  }
  if (user.verification_email === 'sent') {
    return 'We sent you a verification link. Open it to verify your account. ' + folderReminder;
  }
  return 'Open the most recent verification link in your inbox. ' + folderReminder;
}

// Use the browser's local clock; toISOString() is UTC and can be a day ahead in the evening.
export function localDateString(now = new Date()) {
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

export function localTimeString(now = new Date()) {
  return `${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

// A schedule is in the past when its date is before today, or it is today and the time has already passed.
// Both values are zero-padded (YYYY-MM-DD and HH:MM), so plain string comparison orders them correctly.
export function isPastSchedule(date, time, now = new Date()) {
  if (!date || !time) return false;
  return `${date}T${time}` < `${localDateString(now)}T${localTimeString(now)}`;
}
