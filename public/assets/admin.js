const shell = document.querySelector('.admin-shell')
if (shell) {
  const toggle = shell.querySelector('[data-menu-toggle]')
  const scrim = shell.querySelector('.admin-scrim')
  const media = matchMedia('(max-width: 760px)')
  const groups = [...shell.querySelectorAll('.admin-nav-group')]
  const previouslyClosed = new Set()
  function drawer(open, restoreFocus = false) {
    shell.classList.toggle('is-drawer-open', open)
    scrim.classList.toggle('d-none', !open)
    shell.querySelector('.admin-content').inert = open
    toggle.setAttribute('aria-expanded', media.matches ? open : !shell.classList.contains('is-collapsed'))
    if (open) shell.querySelector('.admin-sidebar a').focus()
    if (restoreFocus) toggle.focus()
  }
  toggle.addEventListener('click', () => {
    if (media.matches) return drawer(!shell.classList.contains('is-drawer-open'))
    const collapsed = shell.classList.toggle('is-collapsed')
    toggle.setAttribute('aria-expanded', !collapsed)
    for (const group of groups) {
      if (collapsed && !group.open) previouslyClosed.add(group)
      group.open = collapsed || !previouslyClosed.has(group)
    }
    if (!collapsed) previouslyClosed.clear()
  })
  groups.forEach(group => group.querySelector('summary').addEventListener('click', event => {
    if (!media.matches && shell.classList.contains('is-collapsed')) {
      event.preventDefault()
      if (!previouslyClosed.delete(group)) previouslyClosed.add(group)
    }
  }))
  scrim.addEventListener('click', () => drawer(false, true))
  media.addEventListener('change', () => drawer(false))
  drawer(false)
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && shell.classList.contains('is-drawer-open')) drawer(false, true)
    if (event.key === 'Escape') document.querySelectorAll('.admin-dropdown[open]').forEach(details => {
      details.open = false
      details.querySelector('summary').focus()
    })
  })
}
document.addEventListener('click', event => {
  document.querySelectorAll('.admin-dropdown[open]').forEach(details => {
    if (!details.contains(event.target)) details.open = false
  })
})
document.querySelectorAll('[data-open-modal]').forEach(button => button.addEventListener('click', () => {
  const modal = document.getElementById(button.dataset.openModal)
  if (modal.hasAttribute('data-auto-open') && location.pathname.match(/\/\d+$/)) {
    location.href = location.pathname.replace(/\/\d+$/, '') + '?new=1'
  } else modal.showModal()
}))
const autoModal = document.querySelector('dialog[data-auto-open]')
if (autoModal) {
  autoModal.showModal()
  autoModal.addEventListener('cancel', () => {
    if (location.pathname.match(/\/\d+$/)) location.href = location.pathname.replace(/\/\d+$/, '')
  })
}
if (new URLSearchParams(location.search).has('new')) document.querySelector('#editor')?.showModal()
document.querySelectorAll('[data-close-modal]').forEach(link => link.addEventListener('click', event => {
  if (location.pathname.match(/\/\d+$/)) return
  event.preventDefault()
  link.closest('dialog').close()
}))
document.querySelectorAll('[data-image-preview]').forEach(input => input.addEventListener('change', () => {
  const image = input.closest('.admin-upload').querySelector('img')
  if (image.src.startsWith('blob:')) URL.revokeObjectURL(image.src)
  image.hidden = !input.files[0]
  if (input.files[0]) image.src = URL.createObjectURL(input.files[0])
}))
const toast = document.querySelector('.admin-toast')
const notices = document.querySelector('#success-notices')
let enabled = true
try { enabled = localStorage.getItem('afterword-admin-success') !== 'off' } catch {}
if (notices) {
  notices.checked = enabled
  notices.addEventListener('change', () => {
    try { localStorage.setItem('afterword-admin-success', notices.checked ? 'on' : 'off') } catch {}
  })
}
if (toast) {
  if (!enabled && toast.classList.contains('success')) toast.remove()
  toast.querySelector('button').addEventListener('click', () => toast.remove())
  setTimeout(() => toast.remove(), 7000)
}
const links = document.querySelector('#footer-links')
if (links) {
  let index = links.children.length
  document.querySelector('[data-add-link]').addEventListener('click', () => {
    if (links.children.length >= 20) return
    const row = document.createElement('div')
    row.className = 'admin-footer-link'
    row.innerHTML = '<label>Label<input name="links[' + index + '][label]"></label><label>URL<input name="links[' + index +
      '][url]"></label><button type="button" class="admin-secondary" data-remove-link>Remove</button>'
    index++
    links.append(row)
    row.querySelector('input').focus()
  })
  links.addEventListener('click', event => {
    if (event.target.closest('[data-remove-link]')) event.target.closest('.admin-footer-link').remove()
  })
}
document.querySelectorAll('[popovertarget]').forEach(trigger => trigger.addEventListener('click', () => {
  const rect = trigger.getBoundingClientRect()
  const menu = document.getElementById(trigger.getAttribute('popovertarget'))
  menu.style.right = Math.max(8, innerWidth - rect.right) + 'px'
  menu.style.top = rect.bottom > innerHeight - 145 ? 'auto' : (rect.bottom + 5) + 'px'
  menu.style.bottom = rect.bottom > innerHeight - 145 ? (innerHeight - rect.top + 5) + 'px' : 'auto'
}))
const filters = document.querySelector('[data-book-filters]')
if (filters) {
  let timer
  const search = filters.querySelector('input[type=search]')
  search.addEventListener('input', () => {
    clearTimeout(timer)
    timer = setTimeout(() => filters.requestSubmit(), 450)
  })
  filters.querySelectorAll('select').forEach(select => select.addEventListener('change', () => filters.requestSubmit()))
}

document.querySelectorAll('[data-page-url]').forEach(button => button.addEventListener('click', () => {
  if (button.dataset.pageUrl) location.href = button.dataset.pageUrl
}))
const adminDates = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeStyle: 'short' })
document.querySelectorAll('[data-admin-date]').forEach(time => {
  if (time.dataset.adminDate) time.textContent = adminDates.format(new Date(time.dataset.adminDate))
})
const adminPrices = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' })
document.querySelectorAll('[data-admin-amount]').forEach(amount => {
  amount.textContent = adminPrices.format(Number(amount.dataset.adminAmount))
})
document.querySelectorAll('[data-pdf-upload]').forEach(input => input.addEventListener('change', () => {
  const wrapper = input.closest('.admin-upload')
  const link = wrapper.querySelector('[data-pdf-upload-link]')
  if (link.href.startsWith('blob:')) URL.revokeObjectURL(link.href)
  const file = input.files[0]
  const error = file && (file.type !== 'application/pdf' ? 'Select a supported PDF file.' :
    file.size > 25 * 1024 * 1024 ? 'Select a file no larger than 25 MB.' : '')
  input.setCustomValidity(error || '')
  if (error) input.reportValidity()
  link.classList.toggle('d-none', !file || Boolean(error))
  wrapper.querySelector('[data-current-pdf]')?.classList.toggle('d-none', Boolean(file) && !error)
  if (file && !error) {
    link.href = URL.createObjectURL(file)
    link.textContent = 'Preview ' + file.name + ' ↗'
  }
}))
const pdfToggle = document.querySelector('[data-pdf-preview]')
if (pdfToggle) {
  const preview = document.querySelector('#pdf-preview')
  let inserted
  pdfToggle.addEventListener('click', () => {
    if (inserted) {
      inserted.remove()
      inserted = null
    } else {
      inserted = preview.content.firstElementChild.cloneNode(true)
      preview.after(inserted)
    }
    pdfToggle.textContent = inserted ? 'Hide PDF preview' : 'Preview PDF'
    pdfToggle.setAttribute('aria-expanded', Boolean(inserted))
  })
}
