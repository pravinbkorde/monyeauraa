const { books, notices, checkout = {} } = JSON.parse(document.querySelector('#store-data').textContent)
const onlineCheckout = Boolean(checkout.mode)
const price = amount => '₹' + amount.toLocaleString('en-IN')
const escapeText = value => String(value).replace(/[&<>"']/g, letter => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[letter]))
const dialog = document.querySelector('dialog')
const heading = document.querySelector('#store-dialog-title')
const content = document.querySelector('#store-dialog-body')
const cards = [...document.querySelectorAll('[data-book]')]
let category = ''
let panel = null
let selectedBook = null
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

function button(label, style, action, id = '') {
  return '<button class="' + style + '" data-action="' + action + '" data-id="' + id + '">' + label + '</button>'
}
let checkoutMessage = ''
function renderPanel() {
  const book = selectedBook
  heading.textContent = { details: book?.title, checkout: 'Checkout', complete: 'Thank you for reading.' }[panel]
  if (panel === 'details') {
    content.innerHTML = '<p class="muted">' + escapeText(book.category) + ' · Digital edition</p><p>' +
      escapeText(book.description) + '</p><p class="price">' + price(book.price) + '</p>' +
      (book.orderable === false ? '<p role="status">This ebook is unavailable for online checkout.</p>' :
        button('Buy now', 'buy-now', 'checkout', book.id))
  } else if (panel === 'checkout') {
    const unavailable = book.orderable === false
    const totalRow = '<div class="total"><span>Total</span><span>' + price(book.price) + '</span></div>'
    const modeText = checkout.mode === 'test' ? 'Razorpay test mode. No real payment will be collected.' :
      (onlineCheckout ? 'Your PDFs will be emailed after payment is confirmed.' : 'Demo only. No payment will be collected.')
    content.innerHTML = '<p>' + escapeText(book.title) + '</p>' +
      (unavailable ? '<p role="status">Select an available ebook to continue.</p>' :
        '<p class="muted">' + modeText + '</p><form><label>Name<input name="name" required maxlength="160" autocomplete="name"></label>' +
        '<label>Email<input name="email" type="email" required maxlength="254" autocomplete="email"></label>' +
        '<label>Mobile number<input name="phone" type="tel" required maxlength="32" autocomplete="tel"></label>' + totalRow +
        '<button class="primary" type="submit">' + (onlineCheckout ? 'Pay with Razorpay' : 'Place demo order') +
        '</button><p data-checkout-status role="status"></p></form>')
  } else {
    content.innerHTML = '<div class="purchase-notice purchase-notice--confirmation" role="status">' +
      '<div class="purchase-notice-heading"><span class="purchase-notice-label">' +
      (onlineCheckout ? 'Order submitted' : 'Demo order placed') + '</span></div>' +
      (onlineCheckout ? escapeText(checkoutMessage) :
        'Your simulated order is complete. No payment was taken and no email or book was sent.') + '</div>' +
      button('Continue exploring', 'primary', 'close')
  }
  if (!dialog.open) dialog.showModal()
  heading.focus()
}
document.addEventListener('click', event => {
  const trigger = event.target.closest('[data-action]')
  if (!trigger) return
  const { action, id } = trigger.dataset
  if (action === 'close') return dialog.close()
  if (action !== 'details' && action !== 'checkout') return
  const book = books.find(book => String(book.id) === id)
  if (!book) return
  panel = action
  selectedBook = book
  renderPanel()
})
async function checkoutRequest(path, payload) {
  const response = await fetch(path, {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify(payload),
  })
  const data = await response.json()
  if (!response.ok) throw new Error(data.message || 'Checkout is temporarily unavailable.')
  return data
}

dialog.addEventListener('submit', async event => {
  event.preventDefault()
  if (panel !== 'checkout' || !selectedBook || selectedBook.orderable === false) return
  if (onlineCheckout) {
    const form = event.target
    const submit = form.querySelector('button[type=submit]')
    const status = form.querySelector('[data-checkout-status]')
    if (submit.disabled) return
    const data = new FormData(form)
    submit.disabled = true
    status.textContent = 'Opening checkout…'
    let confirmationStarted = false
    try {
      if (typeof window.Razorpay !== 'function') throw new Error('Razorpay checkout could not load. Refresh and try again.')
      const order = await checkoutRequest('/api/checkout/orders', {
        name: data.get('name'), email: data.get('email'), phone: data.get('phone'), books: [selectedBook.id], token: checkout.token,
      })
      const gateway = new window.Razorpay({
        key: order.key, order_id: order.order_id, amount: order.amount, currency: order.currency,
        name: 'moneyauraa.com EBOOKS', prefill: {name: order.name, email: order.email, contact: order.phone},
        modal: {ondismiss() {
          if (!confirmationStarted) {
            submit.disabled = false
            status.textContent = 'Checkout closed.'
            if (!dialog.open) dialog.showModal()
          }
        }},
        async handler(result) {
          if (confirmationStarted) return
          confirmationStarted = true
          try {
            const payment = await checkoutRequest('/api/checkout/confirm', result)
            if (['captured', 'partially_refunded'].includes(payment.status)) {
              const recipient = checkout.mode === 'test' ? 'the configured test inbox' : 'your email address'
              const confirmation = checkout.mode === 'test' ? 'Test payment confirmed.' : 'Payment confirmed.'
              checkoutMessage = payment.delivery_status === 'sent'
                ? confirmation + ' The PDF was sent to ' + recipient + '.'
                : checkout.deliveryConfigured
                  ? confirmation + ' PDF delivery is queued for ' + recipient + '.'
                  : confirmation + ' Test email delivery is disabled.'
            } else {
              checkoutMessage = payment.status === 'refunded' ? 'This payment was refunded.' :
                'Payment confirmation is pending. Your PDFs will be emailed if payment is captured.'
            }
          } catch {
            checkoutMessage = 'Payment confirmation is pending. Keep Razorpay order '+order.order_id+' for reference.'
          }
          panel = 'complete'
          selectedBook = null
          renderPanel()
        },
      })
      gateway.on('payment.failed', () => {
        status.textContent = 'Payment failed. You can retry in Razorpay.'
      })
      dialog.close()
      gateway.open()
    } catch (error) {
      submit.disabled = false
      status.textContent = error.message
      if (!dialog.open) dialog.showModal()
    }
    return
  }
  panel = 'complete'
  selectedBook = null
  renderPanel()
})

const noticeRegion = document.querySelector('.purchase-notice-region')
const queue = [...new Map(notices.map(notice => [notice.name, notice])).values()]
const firstNames = [
  'Aarav', 'Aditi', 'Arjun', 'Ananya', 'Dev', 'Divya', 'Farhan', 'Isha', 'Kavya', 'Meera',
  'Neha', 'Nikhil', 'Priya', 'Rohan', 'Sara', 'Siddharth', 'Tara', 'Vikram', 'Zoya', 'Kiran',
]
const lastNames = [
  'Sharma', 'Patel', 'Rao', 'Menon', 'Joshi', 'Iyer', 'Khan', 'Das', 'Singh', 'Reddy',
  'Sen', 'Nair', 'Gupta', 'Shah', 'Verma', 'Bhat', 'Saxena', 'Bose', 'Shetty', 'Kapoor',
]
const verifiedNames = new Set(queue.map(notice => notice.name))
const demoNames = lastNames.flatMap((_, offset) =>
  firstNames.map((first, index) => first + ' ' + lastNames[(index + offset) % lastNames.length]))
  .filter(name => !verifiedNames.has(name))
const noticeInterval = 5000
const noticeDeadline = Date.now() + 120000
let demoIndex = 0

function showNotice() {
  const duration = Math.min(noticeInterval, noticeDeadline - Date.now())
  if (duration <= 0) {
    noticeRegion.replaceChildren()
    return
  }
  const verified = queue.shift()
  if (!verified && onlineCheckout) {
    noticeRegion.replaceChildren()
    return
  }
  const name = verified?.name ?? demoNames[demoIndex % demoNames.length]
  const title = verified?.title ?? books[demoIndex % books.length].title
  if (!verified) demoIndex++
  noticeRegion.innerHTML = '<div class="purchase-notice" style="--notice-duration:' + duration + 'ms"><strong>' +
    escapeText(name) + '</strong> purchased ' + escapeText(title) + '.</div>'
  setTimeout(showNotice, duration)
}
if (books.length && (queue.length || !onlineCheckout)) setTimeout(showNotice, noticeInterval)
