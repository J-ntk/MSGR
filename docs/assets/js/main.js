/* MSGR — site behaviour (no dependencies).
   Each block is independent so it can move into a component later. */
(function () {
  document.documentElement.classList.add('js');
  var CFG = window.MSGR_CONFIG || {};
  /* ---------- UI texts per language (ru = root, uk = /ua/, kk = /kz/) ---------- */
  var LANG = (document.documentElement.lang || 'ru').slice(0, 2);
  var T = {
    ru: {
      needConsent: 'Пожалуйста, подтвердите согласие на обработку данных.',
      needName: 'Пожалуйста, укажите имя и корректный email.',
      sending: 'Отправляем…',
      sent: 'Спасибо! Заявка отправлена — мы свяжемся с вами в рабочее время.',
      failed: 'Не удалось отправить заявку. Напишите нам в WhatsApp — ответим быстро.',
      badPhone: 'Этот номер телефона выглядит ненастоящим. Проверьте его и укажите код страны, например +7 или +30.',
      dup: 'Заявка с этим email или телефоном у нас уже есть — мы скоро свяжемся с вами. Если срочно, напишите в WhatsApp.',
      bot: 'Не удалось подтвердить, что вы не робот. Обновите страницу и попробуйте ещё раз или напишите в WhatsApp.',
      botWait: 'Проверяем, что вы не робот…',
      next: 'Далее', result: 'Показать результат',
      masterT: 'Магистратура в Греции — реальный вариант',
      masterX: 'В магистратуру документы подаются напрямую в вуз. Мы подберём программы под ваш диплом и проверим требования и стоимость.',
      goodT: 'Шансы хорошие',
      goodX: 'Поступление по квоте для иностранцев идёт по среднему баллу аттестата — с вашими оценками выбор факультетов будет широким.',
      midT: 'Шансы есть — важна стратегия',
      midX: 'Со средним баллом ниже конкурс на популярные факультеты выше, но правильный выбор вузов и порядка приоритетов заметно повышает шансы.',
      eu: ' Для выпускников школ ЕС действует отдельная категория — уточним условия.',
      noGreek: ' Знать греческий для подачи не нужно — на язык будет год после зачисления.',
      tNext: 'Заявки иностранцев принимаются раз в год, обычно в начале июля. Начните готовить документы сейчас — на апостиль и переводы уходит несколько месяцев.',
      tLater: 'Отлично — есть время спокойно подготовить документы и выбрать программы. Начните за 6–8 месяцев до подачи.',
      tExplore: 'Начните с консультации: разберём варианты и сроки, без обязательств.',
      pk: {
        bronze: ['Бронзовый · €1 300', 'Подбор вуза и пошаговые инструкции — для тех, кто готов действовать сам.'],
        silver: ['Серебряный · €2 500', 'Документы, переводы и подача заявки — полностью за вас.'],
        gold: ['Золотой · €5 000', 'Поступление плюс переезд: жильё, встреча, страховка, ВНЖ через юриста.'],
        brilliant: ['Бриллиантовый · €5 700', 'Всё под ключ с гарантиями — родители следят за процессом.']
      }
    },
    uk: {
      needConsent: 'Будь ласка, підтвердьте згоду на обробку даних.',
      needName: 'Будь ласка, вкажіть ім’я та коректний email.',
      sending: 'Надсилаємо…',
      sent: 'Дякуємо! Заявку надіслано — ми зв’яжемося з вами в робочий час.',
      failed: 'Не вдалося надіслати заявку. Напишіть нам у WhatsApp — відповімо швидко.',
      badPhone: 'Цей номер телефону виглядає несправжнім. Перевірте його та вкажіть код країни, наприклад +380 або +30.',
      dup: 'Заявка з цим email або телефоном у нас уже є — ми скоро зв’яжемося з вами. Якщо терміново, напишіть у WhatsApp.',
      bot: 'Не вдалося підтвердити, що ви не робот. Оновіть сторінку та спробуйте ще раз або напишіть у WhatsApp.',
      botWait: 'Перевіряємо, що ви не робот…',
      next: 'Далі', result: 'Показати результат',
      masterT: 'Магістратура в Греції — реальний варіант',
      masterX: 'До магістратури документи подаються безпосередньо до вишу. Ми підберемо програми під ваш диплом і перевіримо вимоги та вартість.',
      goodT: 'Шанси добрі',
      goodX: 'Вступ за квотою для іноземців відбувається за середнім балом атестата — з вашими оцінками вибір факультетів буде широким.',
      midT: 'Шанси є — важлива стратегія',
      midX: 'З нижчим середнім балом конкурс на популярні факультети вищий, але правильний вибір вишів і порядку пріоритетів помітно підвищує шанси.',
      eu: ' Для випускників шкіл ЄС діє окрема категорія — уточнимо умови.',
      noGreek: ' Знати грецьку для подачі не потрібно — на мову буде рік після зарахування.',
      tNext: 'Заявки іноземців приймають раз на рік, зазвичай на початку липня. Почніть готувати документи вже зараз — на апостиль і переклади йде кілька місяців.',
      tLater: 'Чудово — є час спокійно підготувати документи та обрати програми. Почніть за 6–8 місяців до подачі.',
      tExplore: 'Почніть із консультації: розберемо варіанти та строки, без зобов’язань.',
      pk: {
        bronze: ['Бронзовий · €1 300', 'Підбір вишу та покрокові інструкції — для тих, хто готовий діяти сам.'],
        silver: ['Срібний · €2 500', 'Документи, переклади та подача заявки — повністю за вас.'],
        gold: ['Золотий · €5 000', 'Вступ плюс переїзд: житло, зустріч, страховка, посвідка через юриста.'],
        brilliant: ['Діамантовий · €5 700', 'Усе під ключ із гарантіями — батьки стежать за процесом.']
      }
    },
    kk: {
      needConsent: 'Деректерді өңдеуге келісіміңізді растаңыз.',
      needName: 'Атыңызды және дұрыс email көрсетіңіз.',
      sending: 'Жіберілуде…',
      sent: 'Рақмет! Өтінім жіберілді — жұмыс уақытында сізбен байланысамыз.',
      failed: 'Өтінімді жіберу мүмкін болмады. Бізге WhatsApp арқылы жазыңыз — тез жауап береміз.',
      badPhone: 'Бұл телефон нөмірі шынайы емес сияқты. Нөмірді тексеріп, ел кодын көрсетіңіз, мысалы +7 немесе +30.',
      dup: 'Бұл email немесе телефонмен өтінім бізде бар — жақын арада хабарласамыз. Шұғыл болса, WhatsApp-қа жазыңыз.',
      bot: 'Сіздің робот емес екеніңізді растау мүмкін болмады. Бетті жаңартып, қайталап көріңіз немесе WhatsApp-қа жазыңыз.',
      botWait: 'Робот емес екеніңізді тексеріп жатырмыз…',
      next: 'Әрі қарай', result: 'Нәтижені көрсету',
      masterT: 'Грекиядағы магистратура — нақты мүмкіндік',
      masterX: 'Магистратураға құжаттар тікелей ЖОО-ға тапсырылады. Дипломыңызға сай бағдарламаларды таңдап, талаптар мен құнын тексереміз.',
      goodT: 'Мүмкіндігіңіз жақсы',
      goodX: 'Шетелдіктерге арналған квота бойынша қабылдау аттестаттың орташа балы бойынша жүреді — сіздің бағаларыңызбен факультет таңдауы кең болады.',
      midT: 'Мүмкіндік бар — стратегия маңызды',
      midX: 'Орташа балл төмен болса, танымал факультеттерге бәсеке жоғары, бірақ ЖОО мен басымдық ретін дұрыс таңдау мүмкіндікті айтарлықтай арттырады.',
      eu: ' ЕО мектептерінің түлектері үшін жеке санат бар — шарттарын нақтылаймыз.',
      noGreek: ' Өтінім беру үшін грек тілін білу қажет емес — қабылданғаннан кейін тіл үйренуге бір жыл беріледі.',
      tNext: 'Шетелдіктердің өтінімдері жылына бір рет, әдетте шілденің басында қабылданады. Құжаттарды қазірден дайындай бастаңыз — апостиль мен аудармаға бірнеше ай кетеді.',
      tLater: 'Тамаша — құжаттарды асықпай дайындап, бағдарламаларды таңдауға уақыт бар. Өтінім беруден 6–8 ай бұрын бастаңыз.',
      tExplore: 'Кеңестен бастаңыз: нұсқалар мен мерзімдерді міндеттемесіз талдаймыз.',
      pk: {
        bronze: ['Қола · €1 300', 'ЖОО таңдау және қадамдық нұсқаулық — өзі әрекет етуге дайындарға.'],
        silver: ['Күміс · €2 500', 'Құжаттар, аударма және өтінім беру — толығымен біз жасаймыз.'],
        gold: ['Алтын · €5 000', 'Түсу және көшу: тұрғын үй, қарсы алу, сақтандыру, заңгер арқылы ықтиярхат.'],
        brilliant: ['Бриллиант · €5 700', 'Барлығы кепілдікпен толық — ата-аналар процесті бақылайды.']
      }
    },
    en: {
      needConsent: 'Please confirm your consent to the processing of your data.',
      needName: 'Please enter your name and a valid email.',
      sending: 'Sending…',
      sent: 'Thank you! Your request has been sent — we will contact you during working hours.',
      failed: 'We couldn\u2019t send your request. Message us on WhatsApp — we reply quickly.',
      badPhone: 'This phone number does not look real. Please check it and include the country code, e.g. +30.',
      dup: 'We already have a request with this email or phone — we will contact you soon. If it is urgent, message us on WhatsApp.',
      bot: 'We couldn\u2019t confirm that you are not a robot. Please reload the page and try again, or message us on WhatsApp.',
      botWait: 'Checking that you are not a robot…',
      next: 'Next', result: 'Show result',
      masterT: 'A master\u2019s in Greece is a real option',
      masterX: 'For a master\u2019s degree, documents are submitted directly to the university. We\u2019ll find programmes that match your degree and check the requirements and fees.',
      goodT: 'Your chances are good',
      goodX: 'Admission under the quota for foreigners is based on your school certificate average — with your grades you will have a wide choice of faculties.',
      midT: 'You have a chance — strategy matters',
      midX: 'With a lower average, competition for popular faculties is higher, but choosing the right universities and order of priorities noticeably improves your chances.',
      eu: ' A separate category applies to graduates of EU schools — we\u2019ll confirm the terms.',
      noGreek: ' You don\u2019t need Greek to apply — you get a year to learn the language after enrolment.',
      tNext: 'Applications from foreigners are accepted once a year, usually in early July. Start preparing your documents now — apostilles and translations take several months.',
      tLater: 'Great — you have time to prepare your documents and choose programmes calmly. Start 6–8 months before applying.',
      tExplore: 'Start with a consultation: we\u2019ll go through the options and deadlines, with no obligation.',
      pk: {
        bronze: ['Bronze · €1,300', 'University selection and step-by-step instructions — for those ready to act on their own.'],
        silver: ['Silver · €2,500', 'Documents, translations and the application — fully handled for you.'],
        gold: ['Gold · €5,000', 'Admission plus relocation: housing, airport pick-up, insurance, residence permit through a lawyer.'],
        brilliant: ['Diamond · €5,700', 'Fully turnkey with guarantees — parents follow the process.']
      }
    }
  };
  var L = T[LANG] || T.ru;

  function $all(sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); }

  /* ---------- Mobile menu ---------- */
  var burger = document.querySelector('.burger');
  var mobileNav = document.getElementById('mobile-nav');
  if (burger && mobileNav) {
    var closeMenu = function () { mobileNav.classList.remove('is-open'); burger.setAttribute('aria-expanded', 'false'); };
    burger.addEventListener('click', function () {
      var open = mobileNav.classList.toggle('is-open');
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    $all('a', mobileNav).forEach(function (a) { a.addEventListener('click', closeMenu); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && mobileNav.classList.contains('is-open')) { closeMenu(); burger.focus(); }
    });
  }

  /* ---------- Scroll reveal ---------- */
  var items = $all('.reveal');
  window.__reveal = function (root) { $all('.reveal', root).forEach(function (el) { if (window.__io) window.__io.observe(el); else el.classList.add('is-visible'); }); };
  if ('IntersectionObserver' in window) {
    var io = window.__io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('is-visible'); io.unobserve(e.target); } });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    items.forEach(function (el) { io.observe(el); });
  } else {
    items.forEach(function (el) { el.classList.add('is-visible'); });
  }

  /* ---------- Tabs (package switcher) ---------- */
  $all('[data-tabs]').forEach(function (root) {
    var tabs = $all('[role=tab]', root);
    function select(tab, focus) {
      tabs.forEach(function (t) {
        var on = t === tab;
        t.setAttribute('aria-selected', on ? 'true' : 'false');
        t.tabIndex = on ? 0 : -1;
        var panel = document.getElementById(t.getAttribute('aria-controls'));
        if (panel) panel.hidden = !on;
      });
      if (focus) tab.focus();
    }
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { select(t); });
      t.addEventListener('keydown', function (e) {
        var n = null;
        if (e.key === 'ArrowRight' || e.key === 'ArrowDown') n = tabs[(i + 1) % tabs.length];
        if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') n = tabs[(i - 1 + tabs.length) % tabs.length];
        if (e.key === 'Home') n = tabs[0];
        if (e.key === 'End') n = tabs[tabs.length - 1];
        if (n) { e.preventDefault(); select(n, true); }
      });
    });
  });

  /* ---------- Footer year ---------- */
  $all('[data-year]').forEach(function (el) { el.textContent = new Date().getFullYear(); });

  /* ---------- Cookie consent (Google Consent Mode v2) ---------- */
  var cookie = document.getElementById('cookie');
  function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; } }
  function setCookieOffset() {
    if (!cookie) return;
    document.body.style.setProperty('--cookie-h', cookie.hidden ? '0px' : (cookie.offsetHeight + 16) + 'px');
    document.body.classList.toggle('has-cookie', !cookie.hidden);
  }
  function showCookie(show) { if (!cookie) return; cookie.hidden = !show; setCookieOffset(); }
  if (cookie) {
    if (!store('msgr-consent')) showCookie(true);
    $all('[data-consent]', cookie).forEach(function (b) {
      b.addEventListener('click', function () {
        var all = b.getAttribute('data-consent') === 'all';
        store('msgr-consent', all ? 'all' : 'necessary');
        try { window.dispatchEvent(new CustomEvent('msgr:consent', { detail: all ? 'all' : 'necessary' })); } catch (e) {}
        if (typeof window.gtag === 'function') {
          var v = all ? 'granted' : 'denied';
          window.gtag('consent', 'update', { ad_storage: v, ad_user_data: v, ad_personalization: v, analytics_storage: v });
        }
        showCookie(false);
      });
    });
    window.addEventListener('resize', setCookieOffset);
  }
  $all('[data-cookie-settings]').forEach(function (b) { b.addEventListener('click', function () { showCookie(true); var f = cookie && cookie.querySelector('button'); if (f) f.focus(); }); });

  /* ---------- Floating messenger button ---------- */
  $all('[data-fab]').forEach(function (fab) {
    var btn = fab.querySelector('.fab__btn'), menu = fab.querySelector('.fab__menu');
    function set(open) { fab.classList.toggle('is-open', open); menu.hidden = !open; btn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    btn.addEventListener('click', function () { set(menu.hidden); });
    document.addEventListener('click', function (e) { if (!fab.contains(e.target)) set(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !menu.hidden) { set(false); btn.focus(); } });
  });

  /* ---------- Filter chips (universities) ---------- */
  $all('[data-filter]').forEach(function (bar) {
    var target = document.querySelector('[data-filter-target]');
    $all('.chip', bar).forEach(function (chip) {
      chip.addEventListener('click', function () {
        $all('.chip', bar).forEach(function (c) { c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); });
        var v = chip.getAttribute('data-value');
        $all('[data-group]', target).forEach(function (card) {
          card.hidden = !(v === 'all' || card.getAttribute('data-group') === v);
          if (!card.hidden) card.classList.add('is-visible');
        });
      });
    });
  });

  /* ---------- FAQ search ---------- */
  var fs = document.querySelector('[data-faq-search]');
  if (fs) {
    var empty = document.querySelector('[data-faq-empty]');
    fs.addEventListener('input', function () {
      var q = fs.value.trim().toLowerCase(), any = false;
      $all('.faq__group').forEach(function (g) {
        var groupHas = false;
        $all('.faq__item', g).forEach(function (it) {
          var hit = !q || it.textContent.toLowerCase().indexOf(q) > -1;
          it.hidden = !hit; if (hit) groupHas = true;
          if (q && hit) it.open = true; else if (!q) it.open = false;
        });
        g.hidden = !groupHas; if (groupHas) { any = true; g.classList.add('is-visible'); }
      });
      if (empty) empty.hidden = any;
    });
  }

  /* ---------- Attribution: UTM tags + ad click IDs, kept 30 days (last ad click wins) ---------- */
  var ATTR_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'gclid', 'yclid', 'fbclid'];
  function readCookie(n) { var m = document.cookie.match('(?:^|; )' + n + '=([^;]*)'); return m ? decodeURIComponent(m[1]) : ''; }
  function writeCookie(n, v, days) {
    document.cookie = n + '=' + encodeURIComponent(v) + '; max-age=' + days * 86400 + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
  }
  var ATTR = (function () {
    var q = {}, fresh = false;
    try { new URLSearchParams(location.search).forEach(function (v, k) { if (ATTR_KEYS.indexOf(k) > -1 && v) { q[k] = v.slice(0, 200); fresh = true; } }); } catch (e) {}
    if (fresh) {
      // click ID without utm tags: still credit the ad network
      if (!q.utm_source && q.gclid) { q.utm_source = 'google'; q.utm_medium = q.utm_medium || 'cpc'; }
      if (!q.utm_source && q.yclid) { q.utm_source = 'yandex'; q.utm_medium = q.utm_medium || 'cpc'; }
      if (!q.utm_source && q.fbclid) { q.utm_source = 'facebook'; q.utm_medium = q.utm_medium || 'referral'; }
      q.landing = location.pathname;
      q.referrer = document.referrer ? document.referrer.split('/').slice(0, 3).join('/') : '';
      writeCookie('msgr_attr', JSON.stringify(q), 30);
      return q;
    }
    try { var c = JSON.parse(readCookie('msgr_attr') || 'null'); if (c && c.utm_source) return c; } catch (e) {}
    // no ad click: direct visit (keep where it came from for reference)
    var ref = document.referrer && document.referrer.indexOf(location.host) === -1 ? document.referrer.split('/').slice(0, 3).join('/') : '';
    var first = {};
    try { first = JSON.parse(sessionStorage.getItem('msgr_first') || 'null') || {}; } catch (e) {}
    if (!first.landing) { first = { landing: location.pathname, referrer: ref }; try { sessionStorage.setItem('msgr_first', JSON.stringify(first)); } catch (e) {} }
    return { utm_source: 'direct', landing: first.landing, referrer: first.referrer };
  })();
  function attrFields() {
    var o = { page: location.pathname };
    ATTR_KEYS.concat(['landing', 'referrer']).forEach(function (k) { o[k] = ATTR[k] || ''; });
    return o;
  }

  /* ---------- Ad counters: Yandex Metrica + Meta pixel (IDs from the admin panel; only after "Accept all") ---------- */
  var TRK = (window.MSGR_DATA && window.MSGR_DATA.tracking) || {};
  // The new MSGR GA4 property is a separate destination; keep the existing GTM container intact.
  var GA4_ID = 'G-XD7FRR88TQ';
  var ga4On = false;
  function loadGA4() {
    if (ga4On || typeof window.gtag !== 'function') return;
    ga4On = true;
    window['ga-disable-' + GA4_ID] = false;
    window.gtag('consent', 'update', { analytics_storage: 'granted' });
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + GA4_ID;
    document.head.appendChild(s);
    window.gtag('js', new Date());
    window.gtag('config', GA4_ID, { send_page_view: true, allow_google_signals: false, allow_ad_personalization_signals: false });
  }
  var marketingOn = false;
  function loadMarketing() {
    if (marketingOn) return;
    marketingOn = true;
    loadGA4();
    if (TRK.metrikaId) {
      (function (m, e, t, r, i, k, a) { m[i] = m[i] || function () { (m[i].a = m[i].a || []).push(arguments); }; m[i].l = 1 * new Date();
        k = e.createElement(t); a = e.getElementsByTagName(t)[0]; k.async = 1; k.src = r; a.parentNode.insertBefore(k, a); })(window, document, 'script', 'https://mc.yandex.ru/metrika/tag.js', 'ym');
      window.ym(+TRK.metrikaId, 'init', { clickmap: true, trackLinks: true, accurateTrackBounce: true, webvisor: false });
    }
    if (TRK.metaPixelId) {
      (function (f, b, e, v, n, t, s) { if (f.fbq) return; n = f.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
        if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0'; n.queue = []; t = b.createElement(e); t.async = !0; t.src = v;
        s = b.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t, s); })(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
      window.fbq('init', TRK.metaPixelId);
      window.fbq('track', 'PageView');
    }
  }
  try { if (localStorage.getItem('msgr-consent') === 'all') loadMarketing(); } catch (e) {}
  window.addEventListener('msgr:consent', function (e) {
    window['ga-disable-' + GA4_ID] = e.detail !== 'all';
    if (e.detail === 'all') loadMarketing();
  });

  /* One event name everywhere: GA4, existing GTM dataLayer, Yandex Metrica goal, Meta (Lead only for lead_submit) */
  function track(name, params) {
    params = params || {};
    var dl = { event: name };
    Object.keys(params).forEach(function (k) { dl[k] = params[k]; });
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push(dl);
    // Forward only non-identifying, explicit event parameters to this new GA4 destination.
    if (ga4On && store('msgr-consent') === 'all' && typeof window.gtag === 'function') {
      var gp = { send_to: GA4_ID };
      ['form', 'page', 'place', 'quiz_package'].forEach(function (k) { if (typeof params[k] === 'string') gp[k] = params[k]; });
      window.gtag('event', name, gp);
    }
    if (window.ym && TRK.metrikaId) window.ym(+TRK.metrikaId, 'reachGoal', name, params);
    if (window.fbq && TRK.metaPixelId && name === 'lead_submit') window.fbq('track', 'Lead', { content_name: params.form || '' });
  }
  window.msgrTrack = track;

  /* WhatsApp and phone clicks (diagnostics, not conversions) */
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    var h = a.getAttribute('href') || '';
    if (/wa\.me\/|api\.whatsapp\.com|whatsapp:\/\//.test(h)) {
      track('whatsapp_click', { place: a.closest('.header, .mobile-nav') ? 'header' : a.closest('.fab') ? 'floating' : 'block', page: location.pathname });
    } else if (h.indexOf('tel:') === 0) {
      track('phone_click', { page: location.pathname });
    }
  }, true);

  function leadParams(form) {
    var p = { form: form, page: location.pathname };
    ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'].forEach(function (k) { p[k] = ATTR[k] || ''; });
    return p;
  }
  function postLead(d) {
    if (!CFG.leadEndpoint || !window.fetch) return Promise.reject('no-endpoint');
    return fetch(CFG.leadEndpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(d) })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) {
          return r.ok && j && j.ok ? j : Promise.reject((j && j.error) || r.status); // 'phone', 'duplicate', 'bot', 'rate' …
        });
      });
  }

  /* ---------- Lead protection: made-up phone numbers + Cloudflare Turnstile ---------- */
  // The server checks every number per country; this catches the obvious fakes before sending.
  // d = digits of the number (6900000000, 9111111111, 1234567 …)
  function phoneJunk(d) {
    if (d.length < 6) return true;
    if (/(\d)\1{5,}/.test(d)) return true;
    var t = d.slice(-7), u = {};
    t.split('').forEach(function (c) { u[c] = 1; });
    if (Object.keys(u).length <= 2) return true;
    return '01234567890'.indexOf(t) > -1 || '09876543210'.indexOf(t) > -1;
  }
  // Turnstile: loaded when a visitor first touches a form; most people never see it.
  var tsReady = null;
  function tsLoad() {
    if (!tsReady) tsReady = new Promise(function (res, rej) {
      window.msgrTsLoaded = function () { res(window.turnstile); };
      var s = document.createElement('script');
      s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=msgrTsLoaded';
      s.async = true; s.onerror = rej;
      document.head.appendChild(s);
    });
    return tsReady;
  }
  function botCheck(form) {
    var key = CFG.turnstileSiteKey, w = { token: '', id: null, done: false, wait: [] };
    function flush() { var q = w.wait; w.wait = []; q.forEach(function (f) { f(w.token); }); }
    w.get = function () {
      if (!key) return Promise.resolve('');
      start();
      return new Promise(function (res) {
        if (w.token || w.done) return res(w.token);
        w.wait.push(res);
        setTimeout(flush, 25000);
      });
    };
    w.reset = function () { w.token = ''; w.done = false; if (w.id !== null && window.turnstile) window.turnstile.reset(w.id); };
    var started = false;
    function start() {
      if (started || !key) return; started = true;
      var box = document.createElement('div'); box.className = 'cf-ts';
      var btn = form.querySelector('[type=submit]'); btn.parentNode.insertBefore(box, btn);
      tsLoad().then(function (ts) {
        w.id = ts.render(box, {
          sitekey: key, appearance: 'interaction-only', language: 'auto',
          callback: function (t) { w.token = t; w.done = true; flush(); },
          'expired-callback': function () { w.token = ''; w.done = false; },
          'error-callback': function () { w.token = ''; w.done = true; flush(); }
        });
      }).catch(function () { w.done = true; flush(); });
    }
    form.addEventListener('focusin', start);
    form.addEventListener('pointerdown', start);
    return w;
  }
  var started = Date.now();

  /* ---------- Leads: contact form + quiz form ---------- */
  $all('form[data-contact-form]').forEach(function (form) {
    var bc = botCheck(form);
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var status = form.querySelector('.form__status');
      var nameEl = form.querySelector('[name=name]'), mailEl = form.querySelector('[name=email]'), cons = form.querySelector('[name=consent]');
      var telEl = form.querySelector('[name=phone]');
      var bad = [];
      [nameEl, mailEl, cons, telEl].forEach(function (el) { if (el) el.removeAttribute('aria-invalid'); });
      if (nameEl && !nameEl.value.trim()) bad.push(nameEl);
      if (mailEl && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mailEl.value.trim())) bad.push(mailEl);
      if (cons && !cons.checked) bad.push(cons);
      function say(msg, cls, wa) {
        if (!status) return;
        status.className = 'form__status' + (cls ? ' ' + cls : ''); status.textContent = msg;
        if (wa) { var a = document.createElement('a'); a.href = CFG.whatsapp || 'https://wa.me/306942770701'; a.className = 'btn btn--wa btn--sm form__walink'; a.textContent = 'WhatsApp'; a.target = '_blank'; a.rel = 'noopener'; status.appendChild(document.createTextNode(' ')); status.appendChild(a); }
      }
      if (bad.length) {
        bad.forEach(function (el) { el.setAttribute('aria-invalid', 'true'); });
        say(cons && bad.indexOf(cons) > -1 && bad.length === 1 ? L.needConsent : L.needName, 'is-error');
        bad[0].focus();
        return;
      }
      // optional "phone / messenger": a username (@name) is fine, a number must look real
      var pv = telEl ? telEl.value.trim() : '', pd = pv.replace(/\D/g, '');
      if (pv && !(/[^\d\s+\-().]/.test(pv) && pd.length < 7) && (pd.length < 7 || pd.length > 15 || phoneJunk(pd))) {
        telEl.setAttribute('aria-invalid', 'true'); say(L.badPhone, 'is-error'); telEl.focus();
        return;
      }
      var fd = new FormData(form);
      if (fd.get('website')) return; // bot
      var formName = form.getAttribute('data-form') || 'contacts';
      var d = attrFields();
      d.source = form.getAttribute('data-source') || 'Сайт'; d.lang = LANG; d.form = formName; d.t = Date.now() - started;
      fd.forEach(function (v, k) { if (k !== 'website') d[k] = v; });
      var btn = form.querySelector('[type=submit]');
      if (btn) btn.disabled = true;
      say(CFG.turnstileSiteKey && !bc.token ? L.botWait : L.sending);
      bc.get().then(function (tok) {
        d.cf_token = tok; say(L.sending);
        return postLead(d);
      }).then(function () {
        say(L.sent, 'is-ok');
        form.reset(); if (btn) btn.disabled = false; bc.reset();
        track('lead_submit', leadParams(formName));
      }).catch(function (e) {
        // never open the visitor's mail app — offer WhatsApp instead
        if (btn) btn.disabled = false; bc.reset();
        if (e === 'phone' && telEl) { telEl.setAttribute('aria-invalid', 'true'); say(L.badPhone, 'is-error'); telEl.focus(); }
        else if (e === 'duplicate') say(L.dup, 'is-error', true);
        else if (e === 'bot') say(L.bot, 'is-error', true);
        else say(L.failed, 'is-error', true);
      });
    });
  });

  /* ---------- "Родителям" lead form: phone with country picker + mask ---------- */
  $all('form[data-lead-form]').forEach(function (form) {
    var wrap = form.parentNode, done = wrap.querySelector('.pform-done');
    var sel = form.querySelector('[data-cc]'), tel = form.querySelector('[data-phone]');
    var status = form.querySelector('.form__status'), fail = form.querySelector('.form__fail');
    var bc = botCheck(form);
    function msg(k) { var el = form.querySelector('[data-msg="' + k + '"]'); return el ? el.textContent : ''; }
    function opt() { return sel.options[sel.selectedIndex]; }
    // default country: browser region if we list it, otherwise by site language
    (function () {
      var want = { ru: 'RU', uk: 'UA', kk: 'KZ', en: 'GR' }[LANG] || 'RU';
      try { (navigator.languages || [navigator.language]).some(function (l) { var r = (l || '').split('-')[1]; if (r && sel.querySelector('option[value="' + r.toUpperCase() + '"]')) { want = r.toUpperCase(); return true; } }); } catch (e) {}
      sel.value = want;
    })();
    function digits() {
      var d = tel.value.replace(/\D/g, ''), o = opt(), code = o.getAttribute('data-code');
      if (!code) return d;
      if (code !== '7' && d.indexOf(code) === 0 && d.length > +o.getAttribute('data-max')) d = d.slice(code.length); // pasted with the country code
      if (code === '7' && d.length === 11 && d[0] === '7') d = d.slice(1);                              // +7 999 … pasted
      if ((code === '7') && d.length === 11 && d[0] === '8') d = d.slice(1);                            // 8 999 … (RU/KZ trunk prefix)
      if (d.length > +o.getAttribute('data-max') && d[0] === '0') d = d.slice(1);                        // 0 trunk prefix
      return d;
    }
    function fmtPhone(d, code) {
      var g = code === '7' ? [3, 3, 2, 2] : code === '380' || code === '375' || code === '998' || code === '996' || code === '994' || code === '995' || code === '992' ? [2, 3, 2, 2] : code === '30' || code === '1' ? [3, 3, 4] : code === '44' ? [4, 6] : [3, 3, 3, 3, 3];
      var out = [], i = 0;
      g.forEach(function (n) { if (i < d.length) { out.push(d.substr(i, n)); i += n; } });
      if (i < d.length) out.push(d.slice(i));
      return out.join(' ');
    }
    function valid() {
      var d = digits(), o = opt();
      return d.length >= +o.getAttribute('data-min') && d.length <= +o.getAttribute('data-max');
    }
    tel.addEventListener('input', function () {
      var o = opt(); if (!o.getAttribute('data-code')) return; // "other": free input
      var d = digits().slice(0, +o.getAttribute('data-max'));
      var f = fmtPhone(d, o.getAttribute('data-code'));
      if (f !== tel.value) tel.value = f;
      tel.removeAttribute('aria-invalid');
    });
    var EX = { '7': '9001234567', '380': '501234567', '30': '6912345678', '1': '2015550123' };
    function setPlaceholder() {
      var o = opt(), code = o.getAttribute('data-code');
      tel.placeholder = !code ? '+…' : fmtPhone((EX[code] || '1234567890123').slice(0, +o.getAttribute('data-max')), code);
    }
    sel.addEventListener('change', function () { setPlaceholder(); tel.dispatchEvent(new Event('input')); });
    setPlaceholder();
    // the error message disappears as soon as the visitor fixes something
    form.addEventListener('input', function (e) { if (status.classList.contains('is-error')) say(''); if (e.target.removeAttribute) e.target.removeAttribute('aria-invalid'); });
    form.addEventListener('change', function (e) { if (status.classList.contains('is-error')) say(''); if (e.target.removeAttribute) e.target.removeAttribute('aria-invalid'); });
    // hidden attribution fields (also sent with the request)
    var af = attrFields();
    Object.keys(af).forEach(function (k) { var h = form.querySelector('input[type=hidden][name="' + k + '"]'); if (h) h.value = af[k]; });

    function say(t, cls) { status.className = 'form__status' + (cls ? ' ' + cls : ''); status.textContent = t; }
    $all('[name=budget]', form).forEach(function (r) {
      r.addEventListener('mousedown', function () { r._was = r.checked; });
      r.addEventListener('click', function () { if (r._was) { r.checked = false; r._was = false; } });
    });
    form.addEventListener('change', function (e) { if (e.target.name === 'study_year') form.querySelectorAll('.opts')[1].removeAttribute('data-invalid'); });
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (fail) fail.hidden = true;
      var nameEl = form.querySelector('[name=name]'), cons = form.querySelector('[name=consent]'), year = form.querySelector('[name=study_year]:checked');
      [nameEl, tel, cons].forEach(function (el) { el.removeAttribute('aria-invalid'); });
      var yearBox = form.querySelectorAll('.opts')[1]; yearBox.removeAttribute('data-invalid');
      var err = null, focusEl = null;
      if (!nameEl.value.trim()) { err = 'name'; focusEl = nameEl; nameEl.setAttribute('aria-invalid', 'true'); }
      else if (!valid()) { err = 'phone'; focusEl = tel; tel.setAttribute('aria-invalid', 'true'); }
      else if (phoneJunk(digits())) { err = 'badPhone'; focusEl = tel; tel.setAttribute('aria-invalid', 'true'); }
      else if (!year) { err = 'year'; focusEl = yearBox.querySelector('input'); yearBox.setAttribute('data-invalid', 'true'); }
      else if (!cons.checked) { err = 'consent'; focusEl = cons; cons.setAttribute('aria-invalid', 'true'); }
      if (err) { say(msg(err) || L[err], 'is-error'); focusEl.focus(); return; }
      if (form.querySelector('[name=website]').value) return; // bot
      var o = opt(), code = o.getAttribute('data-code');
      var phone = code ? '+' + code + ' ' + fmtPhone(digits(), code) : (tel.value.trim().charAt(0) === '+' ? '' : '+') + tel.value.trim();
      var d = attrFields();
      d.form = 'parents'; d.source = 'Родителям'; d.lang = LANG; d.t = Date.now() - started;
      d.name = nameEl.value.trim(); d.phone = phone; d.consent = 'on';
      d.messenger = (form.querySelector('[name=messenger]:checked') || {}).value || 'whatsapp';
      d.study_year = year.value; d.budget = (form.querySelector('[name=budget]:checked') || {}).value || '';
      var btn = form.querySelector('[type=submit]');
      btn.disabled = true; say(CFG.turnstileSiteKey && !bc.token ? L.botWait : msg('sending'));
      bc.get().then(function (tok) {
        d.cf_token = tok; say(msg('sending'));
        return postLead(d);
      }).then(function (j) {
        bc.reset();
        track('lead_submit', leadParams('parents'));
        var wa = done.querySelector('[data-done-wa]');
        if (wa) wa.href = (CFG.whatsapp || 'https://wa.me/306942770701') + '?text=' + encodeURIComponent(msg('wa') + (j.id ? ' ' + j.id : '') + '. ' + d.name);
        form.hidden = true; done.hidden = false; done.classList.add('is-in'); done.focus();
        wrap.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }).catch(function (e) {
        btn.disabled = false; bc.reset();
        if (e === 'phone') { tel.setAttribute('aria-invalid', 'true'); say(L.badPhone, 'is-error'); tel.focus(); return; }
        say(e === 'duplicate' ? L.dup : e === 'bot' ? L.bot : msg('failed'), 'is-error');
        if (fail) fail.hidden = false;
      });
    });
  });

  /* ---------- Quiz "Проверить шансы" ---------- */
  $all('[data-quiz]').forEach(function (quiz) {
    var steps = $all('.quiz__step', quiz), i = 0;
    var next = quiz.querySelector('[data-quiz-next]'), back = quiz.querySelector('[data-quiz-back]');
    var bar = quiz.querySelector('[data-quiz-progress]'), form = quiz.querySelector('[data-quiz-form]'), res = quiz.querySelector('[data-quiz-result]');
    function answered(n) { return !!steps[n].querySelector('input:checked'); }
    function render() {
      steps.forEach(function (s, k) { s.hidden = k !== i; });
      back.hidden = i === 0;
      next.disabled = !answered(i);
      next.textContent = i === steps.length - 1 ? L.result : L.next;
      bar.style.width = (i / steps.length * 100) + '%';
    }
    steps.forEach(function (s) {
      s.addEventListener('change', function () {
        next.disabled = false;
        setTimeout(function () { if (i < steps.length - 1 && answered(i)) { i++; render(); var f = steps[i].querySelector('input'); if (f) f.focus(); } }, 260);
      });
    });
    back.addEventListener('click', function () { if (i > 0) { i--; render(); } });
    next.addEventListener('click', function () { if (!answered(i)) return; if (i < steps.length - 1) { i++; render(); } else { show(); } });
    var restart = quiz.querySelector('[data-quiz-restart]');
    if (restart) restart.addEventListener('click', function () { form.reset(); i = 0; res.hidden = true; form.hidden = false; render(); });

    function val(n) { var el = form.querySelector('[name=' + n + ']:checked'); return el ? el.value : ''; }
    function label(n) { var el = form.querySelector('[name=' + n + ']:checked'); return el ? el.parentNode.textContent.trim() : ''; }
    var PKID = { bronze: 'pkg-bronze', silver: 'pkg-silver', gold: 'pkg-gold', brilliant: 'pkg-brilliant' };
    // live prices/names from the admin panel (assets/js/site-data.js); falls back to the built-in texts
    function fmtEur(n) { return '€' + String(n).replace(/\B(?=(\d{3})+(?!\d))/g, LANG === 'en' ? ',' : ' '); }
    function pkInfo(pk, lang) {
      var d = (window.MSGR_DATA && window.MSGR_DATA.packages || []).filter(function (p) { return p.id === pk; })[0];
      var fb = (T[lang] || T.ru).pk[pk];
      if (!d) return fb;
      return [(d.name[lang] || d.name.ru) + ' · ' + fmtEur(d.price), d.quiz[lang] || d.quiz.ru || fb[1]];
    }
    function show() {
      bar.style.width = '100%';
      var level = val('level'), grade = val('grade'), school = val('school'), help = val('help'), when = val('when');
      var title, text;
      if (level === 'master') { title = L.masterT; text = L.masterX; }
      else if (grade === 'high' || grade === 'mid') { title = L.goodT; text = L.goodX; }
      else { title = L.midT; text = L.midX; }
      if (school === 'eu') text += L.eu;
      if (val('greek') === 'none') text += L.noGreek;
      var pk = help === 'self' ? 'bronze' : help === 'docs' ? 'silver' : help === 'full' ? 'gold' : 'brilliant';
      var time = when === 'next' ? L.tNext : when === 'later' ? L.tLater : L.tExplore;
      res.querySelector('[data-r-title]').textContent = title;
      res.querySelector('[data-r-text]').textContent = text;
      var info = pkInfo(pk, T[LANG] ? LANG : 'ru');
      res.querySelector('[data-r-pkg]').textContent = info[0];
      res.querySelector('[data-r-pkgtext]').textContent = info[1];
      var link = res.querySelector('[data-r-pkglink]'); link.setAttribute('href', link.getAttribute('href').split('#')[0] + '#' + PKID[pk]);
      res.querySelector('[data-r-time]').textContent = time;
      var summary = ['level', 'school', 'grade', 'greek', 'when', 'help'].map(function (k) { return '• ' + label(k); }).join('\n');
      res.querySelector('[data-r-summary]').value = 'Ответы теста:\n' + summary + '\nРекомендация: ' + pkInfo(pk, 'ru')[0] + ' (язык сайта: ' + LANG + ')';
      form.hidden = true; res.hidden = false; res.focus();
      track('quiz_complete', { quiz_package: pk });
    }
    render();
  });
})();
