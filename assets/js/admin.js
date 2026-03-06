jQuery(function ($) {
  window.CCSmartTOC = window.CCSmartTOC || {};
  window.CCSmartTOC.admin = window.CCSmartTOC.admin || {};

  // ============================================
  // 0) guards (avoid double init)
  // ============================================
  if (window.CCSmartTOC.admin.inited) return;
  window.CCSmartTOC.admin.inited = true;

  // ============================================
  // 1) UI visibility
  // ============================================
  function updateVisibility() {
    var elTop = document.getElementById("cc_toc_pos_top");
    var elLeft = document.getElementById("cc_toc_pos_left");

    var posTop = !!(elTop && elTop.checked);
    var posLeft = !!(elLeft && elLeft.checked);

    var elContent = document.getElementById("cc_position_in_content");
    var elOffset = document.getElementById("cc-table-offset");
    var elOffsetSide = document.getElementById("cc-table-offset-side");
    var elToggle = document.getElementById("cc-toggle-position");

    if (elContent) elContent.style.display = posTop ? "" : "none";
    if (elOffset) elOffset.style.display = posLeft ? "" : "none";
    if (elOffsetSide) elOffsetSide.style.display = posLeft ? "" : "none";
    if (elToggle) elToggle.style.display = posLeft ? "" : "none";
  }

  // ============================================
  // 2) helpers
  // ============================================
  function getEnabledPostTypes() {
    var list = [];
    var nodes = document.querySelectorAll('input[name="cc_toc_post_types[]"]:checked');
    for (var i = 0; i < nodes.length; i++) {
      list.push(nodes[i].value);
    }
    return list;
  }

  function getAdminVar(path, fallback) {
    // path example: ['i18n','placeholder_tax']
    var cur = window.CCSmartTOCAdmin;
    for (var i = 0; i < path.length; i++) {
      var key = path[i];
      if (!cur || typeof cur !== "object" || !(key in cur)) return fallback;
      cur = cur[key];
    }
    return cur === undefined || cur === null || cur === "" ? fallback : cur;
  }

  // ============================================
  // 3) Color Picker init (safe + once)
  // ============================================
  function initColorPickerOnce() {
    if (!window.jQuery || !jQuery.fn || !jQuery.fn.wpColorPicker) return;

    var $fields = jQuery(".cc-color-field");
    if (!$fields.length) return;

    // 避免重複 init：wpColorPicker 會在 wrapper 上加 class
    $fields.each(function () {
      var $input = jQuery(this);
      if ($input.closest(".wp-picker-container").length) return;

      // 只初始化 custom 區塊內的 color（避免影響 theme）
      if (!$input.closest("#cc-custom-scope").length) return;

      $input.wpColorPicker({
        change: function (event, ui) {
          // 關鍵：wpColorPicker 的 change 時，input.value 常常還沒更新
          // 先把新色寫回去，applyCustomToPreview() 才讀得到最新值
          if (ui && ui.color) {
            $input.val(ui.color.toString());
          }

          // 只要已經切到 custom，就立刻更新 preview（不需要滾動）
          if (window.CCSmartTOC.admin.customPreviewApplyNow) {
            window.CCSmartTOC.admin.customPreviewApplyNow();
          }
        },
        clear: function () {
          $input.val("");

          if (window.CCSmartTOC.admin.customPreviewApplyNow) {
            window.CCSmartTOC.admin.customPreviewApplyNow();
          }
        },
      });
    });
  }

  // ============================================
  // 4) Select2 init (init once, no destroy/recreate on post type change)
  // ============================================
  var $termsEl = $(".cc-toc-select2-ajax");
  var $postsEl = $(".cc-toc-select2-posts-ajax");

  function initSelect2TermsOnce() {
    if (!$termsEl.length || !$.fn.select2) return;

    // avoid repetition init
    if ($termsEl.hasClass("select2-hidden-accessible")) return;

    $termsEl.select2({
      width: "100%",
      minimumInputLength: 1,
      placeholder: getAdminVar(["i18n", "placeholder_tax"], "Type to search terms…"),
      ajax: {
        url: getAdminVar(["ajaxurl"], window.ajaxurl),
        dataType: "json",
        delay: 200,
        data: function (params) {
          return {
            action: "cc_toc_search_terms",
            nonce: getAdminVar(["nonce"], ""),
            q: params && params.term ? params.term : "",
            post_types: getEnabledPostTypes(),
          };
        },
        processResults: function (res) {
          var data = res && res.success && res.data ? res.data : res;
          return { results: data && data.results ? data.results : [] };
        },
        cache: false,
      },
    });
  }

  function initSelect2PostsOnce() {
    if (!$postsEl.length || !$.fn.select2) return;

    // avoid repetition init
    if ($postsEl.hasClass("select2-hidden-accessible")) return;

    $postsEl.select2({
      width: "100%",
      minimumInputLength: 1,
      placeholder: getAdminVar(["i18n", "placeholder_posts"], "Type to search posts…"),
      ajax: {
        url: getAdminVar(["ajaxurl"], window.ajaxurl),
        dataType: "json",
        delay: 200,
        data: function (params) {
          return {
            action: "cc_toc_search_posts",
            nonce: getAdminVar(["nonce"], ""),
            q: params && params.term ? params.term : "",
            post_types: getEnabledPostTypes(),
          };
        },
        processResults: function (res) {
          var data = res && res.success && res.data ? res.data : res;
          return { results: data && data.results ? data.results : [] };
        },
        cache: false,
      },
    });
  }

  // ============================================
  // 5) Preview logic (merged from toc-preview.js)
  // ============================================
  function initPreviewOnce() {
    var preview = document.getElementById("cc-theme-preview");
    if (!preview) return;

    if (preview.dataset.ccInited === "1") return;
    preview.dataset.ccInited = "1";

    function getCheckedFrameStyle() {
      var el = document.querySelector('input[name="cc_toc_frame_style"]:checked');
      return el ? el.value || "thin" : "thin";
    }

    function applyFrameStyle(previewEl, frame) {
      previewEl.style.boxShadow = "none";
      previewEl.style.borderStyle = "solid";
      previewEl.style.borderTopWidth = "";
      previewEl.style.borderBottomWidth = "";
      previewEl.style.borderLeftWidth = "";
      previewEl.style.borderRightWidth = "";
      previewEl.style.borderWidth = "1px";
      previewEl.style.borderRadius = "8px";

      switch (frame) {
        case "none":
          previewEl.style.borderWidth = "0";
          previewEl.style.boxShadow = "none";
          break;
        case "thin":
          previewEl.style.borderWidth = "1px";
          break;
        case "medium":
          previewEl.style.borderWidth = "3px";
          break;
        case "tb":
          previewEl.style.borderLeftWidth = "0";
          previewEl.style.borderRightWidth = "0";
          previewEl.style.borderTopWidth = "3px";
          previewEl.style.borderBottomWidth = "3px";
          previewEl.style.borderRadius = "0";
          break;
        case "shadow":
          previewEl.style.borderWidth = "0";
          previewEl.style.boxShadow = "0 6px 20px rgba(0,0,0,.12)";
          break;
        default:
          previewEl.style.borderWidth = "1px";
          break;
      }
    }

    function getCheckedNumberingStyle() {
      var el = document.querySelector('select[name="cc_toc_numbering_style"]');
      return el ? el.value || "none" : "none";
    }

    function getCustomModeEnabled() {
      var el = document.querySelector('input[name="cc_toc_custom_mode"]');
      return el ? !!el.checked : false;
    }

    function getCustomToken(level) {
      var name =
        level === "h2"
          ? "cc_toc_custom_h2"
          : level === "h3"
          ? "cc_toc_custom_h3"
          : level === "h4"
          ? "cc_toc_custom_h4"
          : level === "h5"
          ? "cc_toc_custom_h5"
          : "cc_toc_custom_h2";

      var el = document.querySelector('select[name="' + name + '"]');
      return el ? el.value || " " : " ";
    }

    function pad2(n) {
      n = parseInt(n, 10) || 0;
      return n < 10 ? "0" + n : String(n);
    }

    function toRoman(num, lower) {
      num = parseInt(num, 10) || 0;
      var map = [
        [1000, "M"],
        [900, "CM"],
        [500, "D"],
        [400, "CD"],
        [100, "C"],
        [90, "XC"],
        [50, "L"],
        [40, "XL"],
        [10, "X"],
        [9, "IX"],
        [5, "V"],
        [4, "IV"],
        [1, "I"],
      ];
      var s = "";
      map.forEach(function (pair) {
        while (num >= pair[0]) {
          s += pair[1];
          num -= pair[0];
        }
      });
      return lower ? s.toLowerCase() : s;
    }

    function toAlpha(num, lower) {
      num = parseInt(num, 10) || 0;
      var s = "";
      while (num > 0) {
        num--;
        s = String.fromCharCode(65 + (num % 26)) + s;
        num = Math.floor(num / 26);
      }
      return lower ? s.toLowerCase() : s;
    }

    function cjkInformal(num) {
      var d = ["零", "一", "二", "三", "四", "五", "六", "七", "八", "九"];
      num = parseInt(num, 10) || 0;
      if (num <= 0) return "";
      if (num < 10) return d[num];
      if (num === 10) return "十";
      if (num < 20) return "十" + d[num % 10];
      var tens = Math.floor(num / 10);
      var ones = num % 10;
      return d[tens] + "十" + (ones ? d[ones] : "");
    }

    function cjkFormal(num) {
      var d = ["零", "壹", "貳", "參", "肆", "伍", "陸", "柒", "捌", "玖"];
      num = parseInt(num, 10) || 0;
      if (num <= 0) return "";
      if (num < 10) return d[num];
      if (num === 10) return "拾";
      if (num < 20) return "拾" + d[num % 10];
      var tens = Math.floor(num / 10);
      var ones = num % 10;
      return d[tens] + "拾" + (ones ? d[ones] : "");
    }

    function applyNumberingPreview() {
      var previewEl = document.getElementById("cc-theme-preview");
      if (!previewEl) return;

      var style = getCheckedNumberingStyle();
      var customMode = getCustomModeEnabled();

      // h2~h5 counters for preview
      var c2 = 0,
        c3 = 0,
        c4 = 0,
        c5 = 0;

      function resetBelow(level) {
        if (level <= 2) {
          c3 = 0;
          c4 = 0;
          c5 = 0;
        }
        if (level <= 3) {
          c4 = 0;
          c5 = 0;
        }
        if (level <= 4) {
          c5 = 0;
        }
      }

      function setText(el, text) {
        el.textContent = text || "";
        el.style.display = text ? "inline-block" : "none";
        if (text) el.style.marginRight = "0px";
      }

      // basic symbols: all levels same symbol
      var basicSymbol = {
        none: "",
        disc: "•",
        circle: "○",
        square: "□",
        hyphen: "-",
        bullet: "●",
        dot: "·",
        "arrow-single": "→",
        "arrow-double": "»",
        "arrow-medium": "›",
      };

      function fmt(styleKey, level) {
        // decimal family
        if (styleKey === "number") {
          return String(level === 2 ? c2 : level === 3 ? c3 : level === 4 ? c4 : c5) + ".";
        }

        if (styleKey === "decimal-leading-zero") {
          return pad2(level === 2 ? c2 : level === 3 ? c3 : level === 4 ? c4 : c5) + " |";
        }

        if (styleKey === "decimal") {
          if (level === 2) return String(c2) + ".";
          if (level === 3) return c2 + "." + c3 + ".";
          if (level === 4) return c2 + "." + c3 + "." + c4 + ".";
          return c2 + "." + c3 + "." + c4 + "." + c5 + ".";
        }

        // roman / alpha
        if (styleKey === "upper-roman") {
          if (level === 2) return toRoman(c2, false) + ".";
          if (level === 3) return toRoman(c2, false) + "." + toAlpha(c3, false) + ".";
          if (level === 4) return toRoman(c2, false) + "." + toAlpha(c3, false) + "." + String(c4) + ".";
          return toRoman(c2, false) + "." + toAlpha(c3, false) + "." + String(c4) + "." + String(c5) + ".";
        }

        if (styleKey === "lower-roman") {
          if (level === 2) return toRoman(c2, true) + ".";
          if (level === 3) return toRoman(c2, true) + "." + toAlpha(c3, true) + ".";
          if (level === 4) return toRoman(c2, true) + "." + toAlpha(c3, true) + "." + String(c4) + ".";
          return toRoman(c2, true) + "." + toAlpha(c3, true) + "." + String(c4) + "." + String(c5) + ".";
        }

        if (styleKey === "upper-alpha") {
          if (level === 2) return toAlpha(c2, false) + ".";
          if (level === 3) return toAlpha(c2, false) + "." + String(c3) + ".";
          if (level === 4) return toAlpha(c2, false) + "." + String(c3) + "." + toAlpha(c4, true) + ".";
          return toAlpha(c2, false) + "." + String(c3) + "." + toAlpha(c4, true) + "." + String(c5) + ".";
        }

        if (styleKey === "lower-alpha") {
          if (level === 2) return toAlpha(c2, true) + ".";
          if (level === 3) return toAlpha(c2, true) + "." + String(c3) + ".";
          if (level === 4) return toAlpha(c2, true) + "." + String(c3) + "." + toAlpha(c4, true) + ".";
          return toAlpha(c2, true) + "." + String(c3) + "." + toAlpha(c4, true) + "." + String(c5) + ".";
        }

        // CJK / APA
        if (styleKey === "cjk-informal") {
          if (level === 2) return cjkInformal(c2) + "、";
          if (level === 3) return "(" + cjkInformal(c3) + ")";
          if (level === 4) return "(" + String(c4) + ")";
          return String(c5);
        }

        if (styleKey === "cjk-formal") {
          if (level === 2) return cjkFormal(c2) + "、";
          if (level === 3) return "(" + cjkFormal(c3) + ")";
          if (level === 4) return String(c4) + ".";
          return "(" + String(c5) + ")";
        }

        if (styleKey === "apa-zh") {
          if (level === 2) return cjkFormal(c2) + "、";
          if (level === 3) return cjkInformal(c3) + "、";
          if (level === 4) return "(" + cjkInformal(c4) + ")";
          return String(c5);
        }

        if (styleKey === "apa-en") {
          if (level === 2) return toRoman(c2, false) + ".";
          if (level === 3) return toAlpha(c3, false) + ".";
          if (level === 4) return "(" + toAlpha(c4, false) + ")";
          return toAlpha(c5, true) + ".";
        }

        // MIX
        if (styleKey === "mix-num-1") {
          if (level === 2) return String(c2);
          if (level === 3) return "-";
          if (level === 4) return "▸";
          return "·";
        }

        if (styleKey === "mix-num-2") {
          if (level === 2) return String(c2);
          if (level === 3) return "○";
          if (level === 4) return "▸";
          return "·";
        }

        if (styleKey === "mix-num-3") {
          if (level === 2) return String(c2);
          if (level === 3) return "□";
          if (level === 4) return "▸";
          return "·";
        }

        if (styleKey === "mix-num-4") {
          if (level === 2) return String(c2);
          if (level === 3) return c2 + "." + c3; // dynamic 1.1, 1.2 ...
          if (level === 4) return "○";
          return "·";
        }

        if (styleKey === "mix-basic-1") {
          if (level === 2) return "●";
          if (level === 3) return "○";
          if (level === 4) return "▸";
          return "·";
        }

        if (styleKey === "mix-basic-2") {
          if (level === 2) return "□";
          if (level === 3) return "○";
          if (level === 4) return "▸";
          return "·";
        }

        if (styleKey === "mix-basic-3") {
          if (level === 2) return "●";
          if (level === 3) return "-";
          if (level === 4) return "▸";
          return "·";
        }

        if (styleKey === "mix-basic-4") {
          if (level === 2) return "○";
          if (level === 3) return "▸";
          if (level === 4) return "·";
          return "·";
        }

        if (styleKey === "mix-basic-5") {
          if (level === 2) return "●";
          if (level === 3) return "□";
          if (level === 4) return "▸";
          return "·";
        }

        return null;
      }

      var numEls = previewEl.querySelectorAll(".cc-preview-num");

      for (var i = 0; i < numEls.length; i++) {
        (function (el) {
          var lv = (el.getAttribute("data-level") || "h2").toLowerCase();
          var level = lv === "h2" ? 2 : lv === "h3" ? 3 : lv === "h4" ? 4 : lv === "h5" ? 5 : 2;

          // increment counters in appearance order
          if (level === 2) {
            c2++;
            resetBelow(2);
          }
          if (level === 3) {
            c3++;
            resetBelow(3);
          }
          if (level === 4) {
            c4++;
            resetBelow(4);
          }
          if (level === 5) {
            c5++;
          }

          // Custom mode
          if (customMode) {
            var tokenLv = "h" + level;
            var token = getCustomToken(tokenLv);

            if (token === " " || token === "") {
              setText(el, "");
              return;
            }

            if (token === "%1") {
              var n = level === 2 ? c2 : level === 3 ? c3 : level === 4 ? c4 : c5;
              setText(el, String(n) + ".");
              return;
            }

            if (token === "%1z") {
              var n2 = level === 2 ? c2 : level === 3 ? c3 : level === 4 ? c4 : c5;
              setText(el, pad2(n2) + " |");
              return;
            }

            setText(el, token);
            return;
          }

          // Basic symbols
          if (Object.prototype.hasOwnProperty.call(basicSymbol, style)) {
            setText(el, basicSymbol[style]);
            return;
          }

          // Preset dynamic (including MIX)
          var dyn = fmt(style, level);
          if (dyn !== null) {
            setText(el, dyn);
            return;
          }

          setText(el, "");
        })(numEls[i]);
      }
    }

    function applyPreviewFromInput(input) {
      if (!input) return;

      var title = input.getAttribute("data-title") || "";
      var border = input.getAttribute("data-border") || "";
      var bg = input.getAttribute("data-bg") || "";
      var link = input.getAttribute("data-link") || "";
      var hover = input.getAttribute("data-hover") || "";
      var item = input.getAttribute("data-item") || "";

      var previewEl = document.getElementById("cc-theme-preview");
      if (!previewEl) return;

      // theme colors
      previewEl.style.background = bg || "#fff";
      previewEl.style.borderColor = border || "#ddd";

      // frame style
      var frame = getCheckedFrameStyle();
      applyFrameStyle(previewEl, frame);

      // title
      var titleEl = previewEl.querySelector(".cc-preview-toc-title");
      if (titleEl) titleEl.style.color = title || "#333";

      // items (text)
      var itemEls = previewEl.querySelectorAll(
        ".cc-preview-h2, .cc-preview-h3, .cc-preview-h4, .cc-preview-h5, .cc-preview-list li"
      );
      for (var i = 0; i < itemEls.length; i++) {
        itemEls[i].style.color = item || "#555";
      }

      // numbers
      var numEls = previewEl.querySelectorAll(".cc-preview-num");
      for (var j = 0; j < numEls.length; j++) {
        numEls[j].style.color = item || "#555";
      }

      // links + hover
      var linkEls = previewEl.querySelectorAll(".cc-preview-text");
      for (var k = 0; k < linkEls.length; k++) {
        (function (el) {
          el.style.color = link || item || "#2271b1";
          el.style.cursor = "pointer";

          el.onmouseenter = null;
          el.onmouseleave = null;

          el.onmouseenter = function () {
            if (hover) el.style.color = hover;
          };
          el.onmouseleave = function () {
            el.style.color = link || item || "#2271b1";
          };
        })(linkEls[k]);
      }

      applyNumberingPreview();
    }

    function refresh() {
      var checkedTheme = document.querySelector('input.cc-theme-radio[name="cc_toc_theme_color"]:checked');
      if (checkedTheme) applyPreviewFromInput(checkedTheme);
      else applyNumberingPreview();
    }

    // theme change
    var themeRadios = document.querySelectorAll('input.cc-theme-radio[name="cc_toc_theme_color"]');
    for (var i = 0; i < themeRadios.length; i++) {
      themeRadios[i].addEventListener("change", function () {
        applyPreviewFromInput(this);
      });
    }

    // frame change
    var frameRadios = document.querySelectorAll('input[name="cc_toc_frame_style"]');
    for (var j = 0; j < frameRadios.length; j++) {
      frameRadios[j].addEventListener("change", refresh);
    }

    // numbering style change
    var styleSel = document.querySelector('select[name="cc_toc_numbering_style"]');
    if (styleSel) styleSel.addEventListener("change", refresh);

    // custom mode toggle + per-level selects
    var customModeEl = document.querySelector('input[name="cc_toc_custom_mode"]');
    if (customModeEl) customModeEl.addEventListener("change", refresh);

    var customNames = ["cc_toc_custom_h2", "cc_toc_custom_h3", "cc_toc_custom_h4", "cc_toc_custom_h5"];
    for (var k = 0; k < customNames.length; k++) {
      (function (name) {
        var el = document.querySelector('select[name="' + name + '"]');
        if (el) el.addEventListener("change", refresh);
      })(customNames[k]);
    }

    refresh();
  }

  // ============================================
  // 6) events + boot
  // ============================================
  updateVisibility();

  var posTopEl = document.getElementById("cc_toc_pos_top");
  if (posTopEl) posTopEl.addEventListener("change", updateVisibility);

  var posLeftEl = document.getElementById("cc_toc_pos_left");
  if (posLeftEl) posLeftEl.addEventListener("change", updateVisibility);

  initColorPickerOnce();

  initSelect2TermsOnce();
  initSelect2PostsOnce();

  // post types changed：no need to rebuild select2
  var postTypeInputs = document.querySelectorAll('input[name="cc_toc_post_types[]"]');
  for (var i = 0; i < postTypeInputs.length; i++) {
    postTypeInputs[i].addEventListener("change", function () {
      if ($termsEl.length && $termsEl.hasClass("select2-hidden-accessible")) {
        $termsEl.val(null).trigger("change");
      }
      if ($postsEl.length && $postsEl.hasClass("select2-hidden-accessible")) {
        $postsEl.val(null).trigger("change");
      }
    });
  }

  initPreviewOnce();

  // ============================================
  // 7) Custom scope -> preview uses custom colors when half-visible
  // ============================================
  (function () {
    var preview = document.getElementById("cc-theme-preview");
    var customScope = document.getElementById("cc-custom-scope");

    if (!preview || !customScope) return;

    // reserved preview inline style
    var prevInlineStyle = preview.getAttribute("style") || "";
    var isCustomApplied = false;

    var pick = function (name) {
      return document.querySelector('[name="' + name + '"]');
    };

    var getVal = function (fieldKey) {
      var el = pick("cc_toc_custom_colors[" + fieldKey + "]");
      if (!el) return "";
      return (el.value || "").trim();
    };

    var getCustomFrameStyle = function () {
      var el = pick("cc_toc_custom_frame_style");
      return el ? (el.value || "thin") : "thin";
    };

    // ---------
    // backup/restore child item inline style
    // ---------
    var stashInlineStyleOnce = function (el) {
      if (!el) return;
      if (el.dataset.ccPrevStyle !== undefined) return;
      el.dataset.ccPrevStyle = el.getAttribute("style") || "";
    };

    var restoreInlineStyle = function (el) {
      if (!el) return;
      if (el.dataset.ccPrevStyle === undefined) return;

      var prev = el.dataset.ccPrevStyle;
      if (prev === "") el.removeAttribute("style");
      else el.setAttribute("style", prev);

      delete el.dataset.ccPrevStyle;
    };

    var applyFrameStyleLocal = function (previewEl, frame) {
      previewEl.style.boxShadow = "none";
      previewEl.style.borderStyle = "solid";
      previewEl.style.borderTopWidth = "";
      previewEl.style.borderBottomWidth = "";
      previewEl.style.borderLeftWidth = "";
      previewEl.style.borderRightWidth = "";
      previewEl.style.borderWidth = "1px";
      previewEl.style.borderRadius = "8px";

      switch (frame) {
        case "none":
          previewEl.style.borderWidth = "0";
          previewEl.style.boxShadow = "none";
          break;
        case "thin":
          previewEl.style.borderWidth = "1px";
          break;
        case "medium":
          previewEl.style.borderWidth = "3px";
          break;
        case "tb":
          previewEl.style.borderLeftWidth = "0";
          previewEl.style.borderRightWidth = "0";
          previewEl.style.borderTopWidth = "3px";
          previewEl.style.borderBottomWidth = "3px";
          previewEl.style.borderRadius = "0";
          break;
        case "shadow":
          previewEl.style.borderWidth = "0";
          previewEl.style.boxShadow = "0 6px 20px rgba(0,0,0,.12)";
          break;
        default:
          previewEl.style.borderWidth = "1px";
          break;
      }
    };

    var applyCustomToPreview = function () {
      // only first time switch to custom reserved
      if (!isCustomApplied) {
        prevInlineStyle = preview.getAttribute("style") || "";
      }

      var title = getVal("title_color");
      var link = getVal("link_color");
      var bg = getVal("bg_color");
      var border = getVal("border_color");
      var hover = getVal("hover_color");
      var items = getVal("items_color");

      var titleEl = preview.querySelector(".cc-preview-toc-title");
      stashInlineStyleOnce(titleEl);

      var itemEls = preview.querySelectorAll(
        ".cc-preview-h2, .cc-preview-h3, .cc-preview-h4, .cc-preview-h5, .cc-preview-list li"
      );
      for (var i = 0; i < itemEls.length; i++) stashInlineStyleOnce(itemEls[i]);

      var numEls = preview.querySelectorAll(".cc-preview-num");
      for (var j = 0; j < numEls.length; j++) stashInlineStyleOnce(numEls[j]);

      var linkEls = preview.querySelectorAll(".cc-preview-text");
      for (var k = 0; k < linkEls.length; k++) stashInlineStyleOnce(linkEls[k]);

      // 1) custom border style
      applyFrameStyleLocal(preview, getCustomFrameStyle());

      // 2) background + border color
      if (bg !== "") preview.style.backgroundColor = bg;
      else preview.style.backgroundColor = "transparent";

      if (border !== "") preview.style.borderColor = border;

      // 3) title color
      if (titleEl) {
        if (title !== "") titleEl.style.color = title;
      }

      // 4) item color
      for (var m = 0; m < itemEls.length; m++) {
        if (items !== "") itemEls[m].style.color = items;
      }

      for (var n = 0; n < numEls.length; n++) {
        if (items !== "") numEls[n].style.color = items;
      }

      // 5) link color + hover color
      for (var p = 0; p < linkEls.length; p++) {
        (function (el) {
          var base = link !== "" ? link : (items !== "" ? items : "");
          if (base !== "") el.style.color = base;

          el.style.cursor = "pointer";

          el.onmouseenter = function () {
            if (hover !== "") el.style.color = hover;
          };
          el.onmouseleave = function () {
            var back = link !== "" ? link : (items !== "" ? items : "");
            if (back !== "") el.style.color = back;
          };
        })(linkEls[p]);
      }

      preview.style.setProperty("--cc-preview-link", link || "");
      preview.style.setProperty("--cc-preview-hover", hover || "");
      preview.style.setProperty("--cc-preview-title", title || "");
      preview.style.setProperty("--cc-preview-border", border || "");
      preview.style.setProperty("--cc-preview-bg", bg || "");
      preview.style.setProperty("--cc-preview-items", items || "");

      isCustomApplied = true;
    };

    var restorePreview = function () {
      if (!isCustomApplied) return;

      var titleEl = preview.querySelector(".cc-preview-toc-title");
      restoreInlineStyle(titleEl);

      var itemEls = preview.querySelectorAll(
        ".cc-preview-h2, .cc-preview-h3, .cc-preview-h4, .cc-preview-h5, .cc-preview-list li"
      );
      for (var i = 0; i < itemEls.length; i++) restoreInlineStyle(itemEls[i]);

      var numEls = preview.querySelectorAll(".cc-preview-num");
      for (var j = 0; j < numEls.length; j++) restoreInlineStyle(numEls[j]);

      var linkEls = preview.querySelectorAll(".cc-preview-text");
      for (var k = 0; k < linkEls.length; k++) {
        // clear hover handler，avoid reflence theme
        linkEls[k].onmouseenter = null;
        linkEls[k].onmouseleave = null;
        restoreInlineStyle(linkEls[k]);
      }

      // 2) Restore the container (including frame/bg/border and CSS variables)
      preview.setAttribute("style", prevInlineStyle);

      // 3) Reapply the theme preview (to properly restore the theme's items/links)
      if (typeof window.ccUpdateThemePreview === "function") {
        window.ccUpdateThemePreview();
      }

      isCustomApplied = false;
    };

    // Allow wpColorPicker change to force-update the custom preview even without scrolling
    window.CCSmartTOC.admin.customPreviewApplyNow = function () {
      if (!isCustomApplied) return; // 尚未切到 custom preview 就不更新，避免污染 theme
      applyCustomToPreview();
    };

    // ============================================
    // scroll rule:
    // - customScope top <= 40% viewport => apply custom (enter point)
    // - customScope top  > 40% viewport => restore theme (exit point)
    // ============================================
    var ticking = false;

    var checkCustomByTopOffset = function () {
      var rect = customScope.getBoundingClientRect();
      var triggerY = window.innerHeight * 0.4;

      if (rect.top <= triggerY) {
        if (!isCustomApplied) applyCustomToPreview();
        else applyCustomToPreview();
      } else {
        if (isCustomApplied) restorePreview();
      }
    };

    var onScrollOrResize = function () {
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(function () {
        ticking = false;
        checkCustomByTopOffset();
      });
    };

    // passive support (ES5-safe)
    var supportsPassive = false;
    try {
      var opts = Object.defineProperty({}, "passive", {
        get: function () {
          supportsPassive = true;
        },
      });
      window.addEventListener("testPassive", null, opts);
      window.removeEventListener("testPassive", null, opts);
    } catch (e) {}

    var scrollOpts = supportsPassive ? { passive: true } : false;

    window.addEventListener("scroll", onScrollOrResize, scrollOpts);
    window.addEventListener("resize", onScrollOrResize);

    // init
    checkCustomByTopOffset();

    // When the custom section is visible, color changes should reflect immediately
    var liveInputs = customScope.querySelectorAll(
      'input.cc-color-field, select[name="cc_toc_custom_frame_style"]'
    );
    for (var i = 0; i < liveInputs.length; i++) {
      liveInputs[i].addEventListener("input", function () {
        if (isCustomApplied) applyCustomToPreview();
      });
      liveInputs[i].addEventListener("change", function () {
        if (isCustomApplied) applyCustomToPreview();
      });
    }
  })();
});