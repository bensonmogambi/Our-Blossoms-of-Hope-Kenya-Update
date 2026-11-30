
(function() {
  "use strict";

  /**
   * Easy selector helper function
   */
  const select = (el, all = false) => {
    el = el.trim()
    if (all) {
      return [...document.querySelectorAll(el)]
    } else {
      return document.querySelector(el)
    }
  }

  /**
   * Easy event listener function
   */
  const on = (type, el, listener, all = false) => {
    let selectEl = select(el, all)
    if (selectEl) {
      if (all) {
        selectEl.forEach(e => e.addEventListener(type, listener))
      } else {
        selectEl.addEventListener(type, listener)
      }
    }
  }

  /**
   * Easy on scroll event listener 
   */
  const onscroll = (el, listener) => {
    el.addEventListener('scroll', listener)
  }

  /**
   * Navbar links active state on scroll
   */
  let navbarlinks = select('#navbar .scrollto', true)
  const navbarlinksActive = () => {
    let position = window.scrollY + 200
    navbarlinks.forEach(navbarlink => {
      if (!navbarlink.hash) return
      let section = select(navbarlink.hash)
      if (!section) return
      if (position >= section.offsetTop && position <= (section.offsetTop + section.offsetHeight)) {
        navbarlink.classList.add('active')
      } else {
        navbarlink.classList.remove('active')
      }
    })
  }
  window.addEventListener('load', navbarlinksActive)
  onscroll(document, navbarlinksActive)

  /**
   * Scrolls to an element with header offset
   */
  const scrollto = (el) => {
    let header = select('#header')
    let offset = header.offsetHeight

    if (!header.classList.contains('header-scrolled')) {
      offset -= 20
    }

    let elementPos = select(el).offsetTop
    window.scrollTo({
      top: elementPos - offset,
      behavior: 'smooth'
    })
  }

  /**
   * Toggle .header-scrolled class to #header when page is scrolled
   */
  let selectHeader = select('#header')
  if (selectHeader) {
    const headerScrolled = () => {
      if (window.scrollY > 100) {
        selectHeader.classList.add('header-scrolled')
      } else {
        selectHeader.classList.remove('header-scrolled')
      }
    }
    window.addEventListener('load', headerScrolled)
    onscroll(document, headerScrolled)
  }

  /**
   * Back to top button
   */
  let backtotop = select('.back-to-top')
  if (backtotop) {
    const toggleBacktotop = () => {
      if (window.scrollY > 100) {
        backtotop.classList.add('active')
      } else {
        backtotop.classList.remove('active')
      }
    }
    window.addEventListener('load', toggleBacktotop)
    onscroll(document, toggleBacktotop)
  }

  /**
   * Mobile nav toggle
   */
  on('click', '.mobile-nav-toggle', function(e) {
    select('#navbar').classList.toggle('navbar-mobile')
    this.classList.toggle('bi-list')
    this.classList.toggle('bi-x')
  })

  /**
   * Scrool with ofset on links with a class name .scrollto
   */
  on('click', '.scrollto', function(e) {
    if (select(this.hash)) {
      e.preventDefault()

      let navbar = select('#navbar')
      if (navbar.classList.contains('navbar-mobile')) {
        navbar.classList.remove('navbar-mobile')
        let navbarToggle = select('.mobile-nav-toggle')
        navbarToggle.classList.toggle('bi-list')
        navbarToggle.classList.toggle('bi-x')
      }
      scrollto(this.hash)
    }
  }, true)

  /**
   * Scroll with ofset on page load with hash links in the url
   */
  window.addEventListener('load', () => {
    if (window.location.hash) {
      if (select(window.location.hash)) {
        scrollto(window.location.hash)
      }
    }
  });

  /**
   * Preloader
   */
  let preloader = select('#preloader');
  if (preloader) {
    window.addEventListener('load', () => {
      preloader.remove()
    });
  }

  /**
   * Testimonials slider
   */
  new Swiper('.testimonials-slider', {
    speed: 600,
    loop: true,
    autoplay: {
      delay: 5000,
      disableOnInteraction: false
    },
    slidesPerView: 'auto',
    pagination: {
      el: '.swiper-pagination',
      type: 'bullets',
      clickable: true
    }
  });

  /**
   * Portfolio gallery
   * Photos come from data/gallery.json (managed in /admin). If that file
   * can't be loaded, the photos already written in index.html are used.
   */
  const safeSrc = (src) => typeof src === 'string' && /^(assets|uploads)\/[\w\-./]+\.(jpe?g|png|webp)$/i.test(src) && !src.includes('..')
  const safeKey = (k) => typeof k === 'string' && /^[a-z0-9-]+$/.test(k)

  const buildGallery = (data, container, filters) => {
    const cats = data.categories || {}
    const items = (data.items || []).filter(i => safeSrc(i.src) && safeKey(i.category))
    if (!items.length) return

    // Filter buttons
    filters.innerHTML = ''
    const addFilter = (filter, label, active) => {
      const li = document.createElement('li')
      li.dataset.filter = filter
      li.textContent = label
      if (active) li.className = 'filter-active'
      filters.appendChild(li)
    }
    addFilter('*', 'All', true)
    Object.keys(cats).filter(safeKey).forEach(k => {
      if (items.some(i => i.category === k)) addFilter('.filter-' + k, cats[k])
    })

    // Photos
    container.innerHTML = ''
    items.forEach(item => {
      const col = document.createElement('div')
      col.className = 'col-lg-4 col-md-6 portfolio-item filter-' + item.category

      const img = document.createElement('img')
      img.src = item.src
      img.className = 'img-fluid'
      img.alt = item.alt || item.title || ''

      const info = document.createElement('div')
      info.className = 'portfolio-info'
      const h4 = document.createElement('h4')
      h4.textContent = item.title || ''
      const p = document.createElement('p')
      p.textContent = cats[item.category] || ''
      const a = document.createElement('a')
      a.href = item.src
      a.className = 'portfolio-lightbox preview-link'
      a.title = item.title || ''
      a.setAttribute('data-gallery', 'portfolioGallery')
      a.setAttribute('aria-label', 'Enlarge ' + (item.title || 'photo'))
      a.innerHTML = '<i class="bx bx-plus"></i>'

      info.append(h4, p, a)
      col.append(img, info)
      container.appendChild(col)
    })
  }

  const imagesLoaded = (container) => Promise.all(
    [...container.querySelectorAll('img')].map(img => img.complete ? null : new Promise(r => { img.onload = img.onerror = r }))
  )

  window.addEventListener('load', async () => {
    const container = select('.portfolio-container')
    const filters = select('#portfolio-flters')
    if (!container || !filters) return

    try {
      const res = await fetch('data/gallery.json', { cache: 'no-cache' })
      if (res.ok) buildGallery(await res.json(), container, filters)
    } catch (e) {
      // offline or opened as a local file: keep the photos in the HTML
    }

    await imagesLoaded(container)

    const portfolioIsotope = new Isotope(container, {
      itemSelector: '.portfolio-item'
    })
    portfolioIsotope.on('arrangeComplete', () => AOS.refresh())

    filters.addEventListener('click', (e) => {
      const li = e.target.closest('li')
      if (!li) return
      filters.querySelectorAll('li').forEach(el => el.classList.remove('filter-active'))
      li.classList.add('filter-active')
      portfolioIsotope.arrange({ filter: li.getAttribute('data-filter') })
    })

    GLightbox({ selector: '.portfolio-lightbox' })
  });

  /**
   * Animation on scroll
   */
  window.addEventListener('load', () => {
    AOS.init({
      duration: 1000,
      easing: "ease-in-out",
      once: true,
      mirror: false
    });
  });

  /**
   * Initiate Pure Counter 
   */
  new PureCounter();

  /**
   * Current year in the footer
   */
  let year = select('#year')
  if (year) year.textContent = new Date().getFullYear()

  /**
   * Contact & newsletter forms
   * Sent through FormSubmit (https://formsubmit.co) - no server needed.
   * The very first submission sends an activation email to FORM_EMAIL;
   * click the link in it once and every later message is delivered.
   */
  const FORM_EMAIL = 'aubreyyholladay01@gmail.com'
  const FORM_ENDPOINT = 'https://formsubmit.co/ajax/' + FORM_EMAIL

  const setStatus = (form, state, text) => {
    // Contact form has its own loading / error / sent boxes
    let loading = form.querySelector('.loading')
    let error = form.querySelector('.error-message')
    let sent = form.querySelector('.sent-message')
    if (loading) {
      loading.style.display = state === 'loading' ? 'block' : 'none'
      error.style.display = state === 'error' ? 'block' : 'none'
      sent.style.display = state === 'sent' ? 'block' : 'none'
      if (state === 'error') error.textContent = text
      return
    }
    // Newsletter form uses a single status line under it
    let status = select('#newsletter-status')
    if (status) {
      status.className = 'newsletter-status ' + state
      status.textContent = text || ''
    }
  }

  select('.js-form', true).forEach(form => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault()

      let data = Object.fromEntries(new FormData(form).entries())
      if (data._honey) return // spam bot filled the hidden field
      delete data._honey

      data._subject = form.dataset.subject || 'New website message'
      data._template = 'table'
      data._captcha = 'false'

      let button = form.querySelector('[type=submit]')
      button.disabled = true
      setStatus(form, 'loading', 'Sending...')

      try {
        let response = await fetch(FORM_ENDPOINT, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify(data)
        })
        let result = await response.json().catch(() => ({}))
        if (!response.ok || result.success === 'false' || result.success === false) {
          throw new Error(result.message || 'Request failed')
        }
        form.reset()
        setStatus(form, 'sent', 'Thank you for subscribing!')
      } catch (err) {
        setStatus(form, 'error', 'Sorry, your message could not be sent. Please email us at ' + FORM_EMAIL + ' or call +254 797 515586.')
      } finally {
        button.disabled = false
      }
    })
  })

})()