const { books, notices } = JSON.parse(document.querySelector('#store-data').textContent)
const key = 'afterword-cart'
const price = amount => '₹' + amount.toLocaleString('en-IN')
const escapeText = value => String(value).replace(/[&<>"']/g, letter => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[letter]))
const dialog = document.querySelector('dialog')
const heading = document.querySelector('#store-dialog-title')
const content = document.querySelector('#store-dialog-body')
const bag = document.querySelector('header [data-action="bag"]')
const cards = [...document.querySelectorAll('[data-book]')]
let cart = {}
let category = ''
let panel = null
let selectedBook = null
try {
  const saved = JSON.parse(localStorage.getItem(key)) ?? {}
  cart = Object.fromEntries(Object.entries(saved).filter(([id, count]) =>
    /^[1-9][0-9]*$/.test(id) && Number.isInteger(count) && count > 0
  ).map(([id, count]) => [id, Math.min(99, count)]))
} catch {}
const search = document.querySelector('input[type=search]')
const filters = [...document.querySelectorAll('.tools [data-category]')]
function filterBooks() {
  const query = search.value.trim().toLowerCase()
  let matches = 0
  for (const card of cards) {
    card.hidden = Boolean(category && card.dataset.categoryId !== category) ||
      !card.querySelector('h3').textContent.toLowerCase().includes(query)
    matches += Number(!card.hidden)
  }
  document.querySelector('#no-books').hidden = matches > 0
}
filters.forEach(button => button.addEventListener('click', () => {
  category = button.dataset.category
  filters.forEach(option => {
    option.classList.toggle('active', option === button)
    option.setAttribute('aria-pressed', option === button)
  })
  filterBooks()
}))
search.addEventListener('input', filterBooks)
document.querySelectorAll('[data-price]').forEach(element => {
  element.textContent = price(Number(element.dataset.price))
})

function updateBag() {
  bag.textContent = 'Bag (' + books.reduce((sum, book) => sum + (cart[book.id] || 0), 0) + ')'
  try { localStorage.setItem(key, JSON.stringify(cart)) } catch {}
}

function button(label, style, action, id = '') {
  return '<button class="' + style + '" data-action="' + action + '" data-id="' + id + '">' + label + '</button>'
}
function renderPanel(focus = true) {
  const book = selectedBook
  const total = books.reduce((sum, item) => sum + item.price * (cart[item.id] || 0), 0)
  const totalRow = '<div class="total"><span>Total</span><span>' + price(book?.price ?? total) + '</span></div>'
  heading.textContent = { details: book?.title, bag: 'Your bag', checkout: 'Checkout', complete: 'Thank you for reading.' }[panel]
  if (panel === 'details') {
    content.innerHTML = '<p class="muted">' + escapeText(book.category) + ' · Digital edition</p><p>' +
      escapeText(book.description) + '</p><p class="price">' + price(book.price) + '</p>' +
      button('Buy now', 'buy-now', 'checkout', book.id) + ' ' + button('View bag', 'outline', 'bag')
  } else if (panel === 'bag') {
    content.innerHTML = total > 0 ? books.filter(item => cart[item.id]).map(item => {
      const title = escapeText(item.title)
      return '<div class="line"><div>' + title + '<br><span class="muted">' + price(item.price) +
        '</span></div><div><button aria-label="Decrease quantity of ' + title + '" data-id="' + item.id +
        '" data-action="remove">−</button> <span aria-live="polite">' + cart[item.id] +
        '</span> <button aria-label="Increase quantity of ' + title + '" data-id="' + item.id +
        '" data-action="add">+</button></div></div>'
    }).join('') + totalRow + button('Continue to checkout', 'primary', 'checkout') :
      '<p>Your bag is empty.</p>' + button('Explore books', 'primary', 'close')
  } else if (panel === 'checkout') {
    content.innerHTML = (book ? '<p>' + escapeText(book.title) + '</p>' : '') +
      '<p class="muted">Demo only. No payment will be collected.</p><form><label>Name<input required autocomplete="name"></label>' +
      '<label>Email<input type="email" required autocomplete="email"></label>' + totalRow +
      '<button class="primary" type="submit">Place demo order</button></form>'
  } else {
    content.innerHTML = '<p>Your simulated order is complete. No payment was taken and no email or book was sent.</p>' +
      button('Continue exploring', 'primary', 'close')
  }
  if (!dialog.open) dialog.showModal()
  if (focus) heading.focus()
}
document.addEventListener('click', event => {
  const trigger = event.target.closest('[data-action]')
  if (!trigger) return
  const { action, id } = trigger.dataset
  if (action === 'close') return dialog.close()
  if (action === 'add' || action === 'remove') {
    cart[id] = Math.min(99, (cart[id] || 0) + (action === 'add' ? 1 : -1))
    if (cart[id] < 1) delete cart[id]
    updateBag()
    renderPanel(!cart[id])
    content.querySelector('[data-action="' + action + '"][data-id="' + id + '"]')?.focus()
    return
  }
  panel = action
  selectedBook = books.find(book => String(book.id) === id)
  renderPanel()
})
dialog.addEventListener('submit', event => {
  event.preventDefault()
  if (!selectedBook) cart = {}
  updateBag()
  panel = 'complete'
  selectedBook = null
  renderPanel()
})
updateBag()

const noticeRegion = document.querySelector('.purchase-notice-region')
const queue = [...new Map(notices.map(notice => [notice.name, notice])).values()]
const deadline = Date.now() + 120000
function showNotice() {
  if (!queue.length || Date.now() >= deadline) return
  const { name, title } = queue.shift()
  const duration = Math.min(4000, deadline - Date.now())
  noticeRegion.innerHTML = '<div class="purchase-notice" style="--notice-duration:' + duration +
    'ms"><div class="purchase-notice-heading"><span class="purchase-notice-label">E-BOOK purchase</span></div><strong>' +
    escapeText(name) + '</strong> purchased ' + escapeText(title) + '.</div>'
  setTimeout(() => { noticeRegion.replaceChildren() }, duration)
  setTimeout(showNotice, duration + 5000 + Math.floor(Math.random() * 3001))
}
if (queue.length) setTimeout(showNotice, 3000)
