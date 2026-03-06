(function () {
  'use strict';

  // -----------------------------
  // Namespace + guard (avoid double init)
  // -----------------------------
  window.CCSmartTOC = window.CCSmartTOC || {};
  window.CCSmartTOC.frontend = window.CCSmartTOC.frontend || {};

  if (window.CCSmartTOC.frontend.inited) return;
  window.CCSmartTOC.frontend.inited = true;

  // -----------------------------
  // i18n
  // -----------------------------
  function extend(target) {
    target = target || {};
    for (var i = 1; i < arguments.length; i++) {
      var src = arguments[i];
      if (!src || typeof src !== 'object') continue;
      for (var k in src) {
        if (Object.prototype.hasOwnProperty.call(src, k)) {
          target[k] = src[k];
        }
      }
    }
    return target;
  }

  var t = extend(
    {
      expandToc: 'Expand table of contents',
      collapseToc: 'Collapse table of contents',
      hideToc: 'Hide table of contents',
      showToc: 'Show table of contents'
    },
    (window.CC_SMART_TOC_I18N && typeof window.CC_SMART_TOC_I18N === 'object')
      ? window.CC_SMART_TOC_I18N
      : {}
  );

  // -----------------------------
  // Utilities
  // -----------------------------
  function $(sel, root) {
    root = root || document;
    return root.querySelector(sel);
  }

  function $$(sel, root) {
    root = root || document;
    return root.querySelectorAll(sel);
  }

  function getFixThreshold() {
  var v =
    (typeof window.CCTocConfig !== 'undefined' && window.CCTocConfig.fixThreshold)
      ? parseInt(window.CCTocConfig.fixThreshold, 10)
      : 80;

  return (isFinite(v) ? v : 80);
}

function getScrollSpyOffset() {
  var v =
    (typeof window.CCTocConfig !== 'undefined' && window.CCTocConfig.scrollSpyOffset)
      ? parseInt(window.CCTocConfig.scrollSpyOffset, 10)
      : 300;

  return (isFinite(v) ? v : 300);
}

function getSmoothScrollOffset() {
  var v =
    (typeof window.CCTocConfig !== 'undefined' && window.CCTocConfig.smoothScrollOffset)
      ? parseInt(window.CCTocConfig.smoothScrollOffset, 10)
      : 80;

  return (isFinite(v) ? v : 80);
}

  function isMobile() {
    return window.innerWidth <= 768;
  }

  function getPageYOffset() {
    return window.pageYOffset || document.documentElement.scrollTop || 0;
  }

    // Passive event listener support detection (ES5-safe)
  function supportsPassive() {
    var passive = false;
    try {
      var opts = Object.defineProperty({}, 'passive', {
        get: function () {
          passive = true;
        }
      });
      var noop = function () {};
      window.addEventListener('testPassive', noop, opts);
      window.removeEventListener('testPassive', noop, opts);
    } catch (e) {}
    return passive;
  }

  var _supportsPassive = supportsPassive();
  var _passiveTrue = _supportsPassive ? { passive: true } : false;

  function escapeCssId(id) {
    if (window.CSS && typeof window.CSS.escape === 'function') {
      return window.CSS.escape(id);
    }
    // Fallback: minimal escaping (keeps behavior close, avoids hard crash)
    return String(id).replace(/([ !"#$%&'()*+,.\/:;<=>?@\[\\\]^`{|}~])/g, '\\$1');
  }

  // -----------------------------
  // 0. Show the side handle after scrolling past a threshold
  // -----------------------------
  document.addEventListener('DOMContentLoaded', function () {
    var el = document.querySelector('.cc-toc-side-handle');
    if (!el) return;

    var THRESHOLD = 400;

    function update() {
      var y = window.scrollY || document.documentElement.scrollTop;
      if (y > THRESHOLD) el.classList.add('is-visible');
      else el.classList.remove('is-visible');
    }

    update();
    window.addEventListener('scroll', update, _passiveTrue);
  });

  // -----------------------------
  // 1. Inline/Sidebar TOC toggle
  // -----------------------------
  function cc_toggle_toc_single(btn) {
    if (!btn) return;

    // In-content auto-insert
    var toc = btn.closest ? btn.closest('.cc-toc-inline .cc-toc') : null;

    // Shortcode / block (sidebar widget / sidebar area)
    if (!toc && btn.closest) toc = btn.closest('.cc-toc-sidebar .cc-toc');

    if (!toc) return;

    var list = toc.querySelector('.cc-toc-list');

    if (!list) return;

    list.style.overflow = 'hidden';

    var isOpen = list.classList.contains('open');

    if (isOpen) {
      // Expanded -> collapsed
      list.style.maxHeight = list.scrollHeight + 'px';
      requestAnimationFrame(function () {
        list.style.maxHeight = '0px';
      });

      list.classList.remove('open');

      btn.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-label', t.expandToc);
      list.setAttribute('aria-hidden', 'true');

      //list.style.marginTop = '0px';
    } else {
      // Collapsed -> expanded
      list.style.maxHeight = list.scrollHeight + 'px';
      //list.style.marginTop = '20px';
      list.classList.add('open');

      btn.setAttribute('aria-expanded', 'true');
      btn.setAttribute('aria-label', t.collapseToc);
      list.setAttribute('aria-hidden', 'false');
    }
  }

  // Keep the legacy global API (avoid breaking existing themes/custom code)
  window.cc_toggle_toc_single = cc_toggle_toc_single;

  // Also attach to the namespace (reduce future global namespace pollution)
  window.CCSmartTOC.frontend.toggleSingle = cc_toggle_toc_single;

  // -----------------------------
  // Runtime state
  // -----------------------------
  var tocLinks = [];
  var headings = []; // { id, el, top }
  var rafScrollSpyPending = false;

  var sidebar = null; // .cc-toc-sidebar (first one, consistent with your current logic)
  var sidebarTop = 0;
  var fixThreshold = 80;
  var stopEl = null;
  var rafFixedPending = false;

  // -----------------------------
  // ScrollSpy cache build & runtime
  // -----------------------------
  function buildScrollSpyCache() {
    tocLinks = [];

    var nodes = $$('.cc-toc a[data-cc-toc-target]');
    if (!nodes || !nodes.length) {
      headings = [];
      return;
    }

    for (var i = 0; i < nodes.length; i++) {
      tocLinks.push(nodes[i]);
    }

    if (!tocLinks.length) {
      headings = [];
      return;
    }

    var offset = getScrollSpyOffset();

    var y = getPageYOffset();

    headings = [];

    for (var j = 0; j < tocLinks.length; j++) {
      var link = tocLinks[j];
      var id = link.getAttribute('data-cc-toc-target');
      var el = id ? document.getElementById(id) : null;
      if (!el) continue;

      var rect = el.getBoundingClientRect();
      var top = rect.top + y - offset;

      headings.push({ id: id, el: el, top: top });
    }

    headings.sort(function (a, b) {
      return a.top - b.top;
    });
  }

  function runScrollSpy() {
    if (!headings.length || !tocLinks.length) return;

    var scrollPos = getPageYOffset();
    var currentId = null;

    // Headings are sorted; a linear scan is sufficient (typically small list)
    for (var i = 0; i < headings.length; i++) {
      if (scrollPos >= headings[i].top) currentId = headings[i].id;
      else break;
    }

    // Update active state
    for (var j = 0; j < tocLinks.length; j++) {
      var link = tocLinks[j];
      var li = link.closest ? link.closest('li') : null;
      if (!li) continue;

      var id = link.getAttribute('data-cc-toc-target');
      if (id && id === currentId) li.classList.add('active');
      else li.classList.remove('active');
    }
  }

  function onScrollSpyRaf() {
    if (rafScrollSpyPending) return;
    rafScrollSpyPending = true;
    requestAnimationFrame(function () {
      rafScrollSpyPending = false;
      runScrollSpy();
    });
  }

  // -----------------------------
  // Smooth scroll + side TOC close rules
  // -----------------------------
  function bindTocLinkClicks() {
    if (!tocLinks.length) return;

    for (var i = 0; i < tocLinks.length; i++) {
      (function (link) {
        link.addEventListener(
          'click',
          function (e) {
            var targetId = this.getAttribute('data-cc-toc-target');
            var target = targetId ? document.getElementById(targetId) : null;
            if (!target) return;

            e.preventDefault();

            var rect = target.getBoundingClientRect();
            var offsetTop = getPageYOffset() + rect.top - getSmoothScrollOffset();

            window.scrollTo({ top: offsetTop, behavior: 'smooth' });

            // Side TOC close behavior (same as your logic)
            var closeDesktop = false;
              if (window.CC_TOC_CLOSE_DESKTOP && typeof window.CC_TOC_CLOSE_DESKTOP.enabled !== 'undefined') {
                var v = window.CC_TOC_CLOSE_DESKTOP.enabled;
                closeDesktop = (v === true || v === 1 || v === '1');
              }


            if (this.closest && this.closest('.cc-toc-side') && (isMobile() || closeDesktop)) {
              var sideToc = $('.cc-toc-side');
              var leftHandle = $('.cc-toc-side-handle');
              if (sideToc && leftHandle) {
                sideToc.classList.add('collapsed');
                leftHandle.style.display = 'flex';
              }
            }
          },
          false
        );
      })(tocLinks[i]);
    }
  }

  // -----------------------------
  // 2.x Force sidebar TOC to be opened initially
  // -----------------------------
  function forceSidebarTocOpen() {
    var sidebarTocs = $$('.cc-toc-sidebar .cc-toc');
    if (!sidebarTocs || !sidebarTocs.length) return;

    for (var i = 0; i < sidebarTocs.length; i++) {
      var toc = sidebarTocs[i];
      var list = toc.querySelector('.cc-toc-list');
      if (!list) continue;

      list.style.overflow = 'hidden';
      list.classList.add('open');
      list.style.maxHeight = list.scrollHeight + 'px';
    }
  }

  // -----------------------------
  // Left-side TOC handle
  // -----------------------------
  function initLeftSideToc() {
    var leftToc = $('.cc-toc-side');
    var leftHandle = $('.cc-toc-side-handle');

    if (!leftToc || !leftHandle) return;

    leftToc.classList.add('collapsed');
    leftHandle.style.display = 'flex';

    var closeBtn = leftToc.querySelector('.cc-toc-toggle-btn[role="button"]');
    if (closeBtn) {
      closeBtn.setAttribute('aria-label', t.hideToc);
      closeBtn.setAttribute('aria-expanded', 'true');
    }

    leftHandle.addEventListener('click', function () {
      leftToc.classList.remove('collapsed');
      leftHandle.style.display = 'none';
    });

    leftToc.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('.cc-toc-toggle-btn') : null;
      if (!btn) return;

      leftToc.classList.add('collapsed');
      leftHandle.style.display = 'flex';
    });
  }

  // -----------------------------
  // 3. Fixed sidebar behavior (lock width + stop at footer)
  // -----------------------------
  function computeSidebarTop() {
    if (!sidebar) return 0;
    return sidebar.getBoundingClientRect().top + getPageYOffset();
  }

  function lockWidthForFixed(el) {
    var w = el.getBoundingClientRect().width;
    el.style.width = w + 'px';
    el.style.maxWidth = w + 'px';
  }

  function unlockWidth(el) {
    el.style.width = '';
    el.style.maxWidth = '';
  }

  function setFixed(isFixed) {
    var hasFixed = sidebar.classList.contains('fixed');

    if (isFixed && !hasFixed) {
      lockWidthForFixed(sidebar);
      sidebar.classList.add('fixed');
    } else if (!isFixed && hasFixed) {
      sidebar.classList.remove('fixed');
      sidebar.style.transform = '';
      unlockWidth(sidebar);
    }
  }

  function applyFooterStop(scrollTop) {
    if (!sidebar.classList.contains('fixed')) {
      sidebar.style.transform = '';
      return;
    }
    if (!stopEl) {
      sidebar.style.transform = '';
      return;
    }

    var footerTop = stopEl.getBoundingClientRect().top + getPageYOffset();
    var sidebarHeight = sidebar.getBoundingClientRect().height;
    var topOffset = fixThreshold;
    var stopGap = 20;

    var limit = footerTop - stopGap;
    var overlap = scrollTop + topOffset + sidebarHeight - limit;

    if (overlap > 0) sidebar.style.transform = 'translateY(' + -overlap + 'px)';
    else sidebar.style.transform = '';
  }

  function runSidebarFixed() {
    if (!sidebar) return;

    var scrollTop = getPageYOffset();
    var shouldFixed = scrollTop + fixThreshold >= sidebarTop;

    setFixed(shouldFixed);
    applyFooterStop(scrollTop);
  }

  function onScrollFixedRaf() {
    if (rafFixedPending) return;
    rafFixedPending = true;
    requestAnimationFrame(function () {
      rafFixedPending = false;
      runSidebarFixed();
    });
  }

  function initSidebarFixed() {
    sidebar = $('.cc-toc-sidebar');
    if (!sidebar) return;

    fixThreshold = getFixThreshold();
    sidebarTop = computeSidebarTop();
    stopEl = $('footer, #colophon, .site-footer');

    // Run once on initialization
    runSidebarFixed();

    window.addEventListener('scroll', onScrollFixedRaf, _passiveTrue);

    window.addEventListener(
      'resize',
      function () {
        // Recalculate positions/width as layout may change
        fixThreshold = getFixThreshold();
        sidebarTop = computeSidebarTop();

        if (sidebar.classList.contains('fixed')) {
          sidebar.classList.remove('fixed');
          unlockWidth(sidebar);
          sidebar.style.transform = '';

          lockWidthForFixed(sidebar);
          sidebar.classList.add('fixed');
        }

        runSidebarFixed();
      },
      _passiveTrue
    );
  }

  // -----------------------------
  // "is-seen" observer
  // -----------------------------
  function initSeenObserver() {
    if (!('IntersectionObserver' in window)) return;

    var observer = new IntersectionObserver(
      function (entries) {
        for (var i = 0; i < entries.length; i++) {
          var entry = entries[i];
          if (!entry.isIntersecting) continue;

          var id = entry.target.id;
          if (!id) continue;

          var safeId = escapeCssId(id);

          var targets = document.querySelectorAll(
            '.cc-toc a[href="#' + safeId + '"], .list-item[data-target="' + safeId + '"]'
          );

          for (var j = 0; j < targets.length; j++) {
            targets[j].classList.add('is-seen');
          }
        }
      },
      {
        rootMargin: '-100px 0px -90% 0px',
        threshold: 0
      }
    );
      // Observe headings that may appear in TOC (h1~h6)
      var hs = document.querySelectorAll('h1[id], h2[id], h3[id], h4[id], h5[id], h6[id]');
      for (var k = 0; k < hs.length; k++) observer.observe(hs[k]);

  }

  // -----------------------------
  // Initialization
  // -----------------------------
  document.addEventListener('DOMContentLoaded', function () {
    initLeftSideToc();

    forceSidebarTocOpen();

    // scrollspy
    buildScrollSpyCache();
    bindTocLinkClicks();
    runScrollSpy();

    window.addEventListener('scroll', onScrollSpyRaf, _passiveTrue);

    window.addEventListener(
      'resize',
      function () {
        buildScrollSpyCache();
        runScrollSpy();
      },
      _passiveTrue
    );

    // sidebar fixed
    initSidebarFixed();

    // seen observer
    initSeenObserver();
  });
})();