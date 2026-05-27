/**
 * quill-image-tools.js
 * Quill エディタ用画像ツール（ドラッグリサイズ・リンク付与）
 *
 * 使い方:
 *   var quill = initQuillEditor({...});
 *   initQuillImageTools(quill);
 */
function initQuillImageTools(quill) {
  var overlay  = null;   // リサイズ枠
  var linkBar  = null;   // リンク入力バー
  var activeImg = null;  // 選択中の img 要素
  var resizing  = false;
  var resizeDir = '';
  var startX    = 0;
  var startW    = 0;

  var root      = quill.root;
  var container = root.parentElement;
  if (getComputedStyle(container).position === 'static') {
    container.style.position = 'relative';
  }

  // ── オーバーレイ（リサイズ枠＋ハンドル）─────────────────────────
  function createOverlay(img) {
    removeOverlay();
    activeImg = img;

    overlay = document.createElement('div');
    overlay.style.cssText =
      'position:absolute;box-sizing:border-box;border:2px solid #0891b2;' +
      'pointer-events:none;z-index:100;';

    // 4コーナーのリサイズハンドル
    [
      { dir: 'nw', t: '-5px', l: '-5px', r: '',     b: '',     cursor: 'nw-resize' },
      { dir: 'ne', t: '-5px', l: '',     r: '-5px',  b: '',     cursor: 'ne-resize' },
      { dir: 'sw', t: '',     l: '-5px', r: '',     b: '-5px',  cursor: 'sw-resize' },
      { dir: 'se', t: '',     l: '',     r: '-5px',  b: '-5px',  cursor: 'se-resize' },
    ].forEach(function (cfg) {
      var h = document.createElement('div');
      h.dataset.dir = cfg.dir;
      h.style.cssText =
        'position:absolute;width:10px;height:10px;background:#0891b2;' +
        'border:2px solid #fff;border-radius:2px;box-sizing:border-box;' +
        'pointer-events:all;z-index:101;cursor:' + cfg.cursor + ';' +
        (cfg.t ? 'top:'    + cfg.t + ';' : '') +
        (cfg.b ? 'bottom:' + cfg.b + ';' : '') +
        (cfg.l ? 'left:'   + cfg.l + ';' : '') +
        (cfg.r ? 'right:'  + cfg.r + ';' : '');
      h.addEventListener('mousedown', onHandleDown);
      overlay.appendChild(h);
    });

    refreshOverlayPos();
    container.appendChild(overlay);
    showLinkBar(img);
  }

  function refreshOverlayPos() {
    if (!overlay || !activeImg) return;
    var ir = activeImg.getBoundingClientRect();
    var cr = container.getBoundingClientRect();
    overlay.style.left   = (ir.left - cr.left + container.scrollLeft) + 'px';
    overlay.style.top    = (ir.top  - cr.top  + container.scrollTop)  + 'px';
    overlay.style.width  = ir.width  + 'px';
    overlay.style.height = ir.height + 'px';
  }

  function removeOverlay() {
    if (overlay)  { overlay.remove();  overlay  = null; }
    if (linkBar)  { linkBar.remove();  linkBar  = null; }
    activeImg = null;
  }

  // ── リンクバー ────────────────────────────────────────────────
  function showLinkBar(img) {
    if (linkBar) linkBar.remove();

    var currentHref = '';
    if (img.parentElement && img.parentElement.tagName === 'A') {
      currentHref = img.parentElement.getAttribute('href') || '';
    }

    linkBar = document.createElement('div');
    linkBar.style.cssText =
      'position:absolute;z-index:102;background:#0f172a;border-radius:8px;' +
      'padding:5px 8px;display:flex;align-items:center;gap:6px;' +
      'box-shadow:0 4px 16px rgba(0,0,0,0.4);pointer-events:all;white-space:nowrap;';

    // リンクアイコン
    var icon = document.createElement('span');
    icon.style.cssText = 'display:flex;align-items:center;flex-shrink:0;';
    icon.innerHTML =
      '<svg width="13" height="13" fill="none" stroke="#64748b" stroke-width="2" viewBox="0 0 24 24">' +
      '<path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101"/>' +
      '<path stroke-linecap="round" stroke-linejoin="round" d="M10.172 13.828a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>' +
      '</svg>';

    // URLインプット
    var input = document.createElement('input');
    input.type = 'text';
    input.placeholder = 'リンクURL（https://...）';
    input.value = currentHref;
    input.style.cssText =
      'background:transparent;border:none;outline:none;color:#e2e8f0;' +
      'font-size:12px;width:220px;font-family:inherit;';

    // 適用ボタン
    var applyBtn = makeBtn('適用', '#0891b2', '#fff');
    applyBtn.addEventListener('click', function () {
      applyLink(img, input.value.trim());
    });

    linkBar.appendChild(icon);
    linkBar.appendChild(input);
    linkBar.appendChild(applyBtn);

    // 解除ボタン（リンクあり時のみ）
    if (currentHref) {
      var removeBtn = makeBtn('解除', 'transparent', '#94a3b8');
      removeBtn.addEventListener('click', function () {
        applyLink(img, '');
      });
      linkBar.appendChild(removeBtn);
    }

    // Enter で適用 / Escape で閉じる
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter')  { applyBtn.click(); e.preventDefault(); }
      if (e.key === 'Escape') { removeOverlay(); }
      e.stopPropagation();
    });

    refreshLinkBarPos();
    container.appendChild(linkBar);
    setTimeout(function () { input.focus(); input.select(); }, 0);
  }

  function refreshLinkBarPos() {
    if (!linkBar || !activeImg) return;
    var ir = activeImg.getBoundingClientRect();
    var cr = container.getBoundingClientRect();
    linkBar.style.top  = (ir.bottom - cr.top  + container.scrollTop  + 6) + 'px';
    linkBar.style.left = (ir.left   - cr.left + container.scrollLeft)     + 'px';
  }

  function applyLink(img, url) {
    var parent = img.parentElement;
    if (url) {
      if (parent && parent.tagName === 'A') {
        parent.href   = url;
        parent.target = '_blank';
        parent.rel    = 'noopener';
      } else {
        var a = document.createElement('a');
        a.href   = url;
        a.target = '_blank';
        a.rel    = 'noopener';
        parent.insertBefore(a, img);
        a.appendChild(img);
      }
    } else {
      if (parent && parent.tagName === 'A') {
        parent.parentElement.insertBefore(img, parent);
        parent.remove();
      }
    }
    quill.update();
    createOverlay(img); // バーを再描画（解除ボタンの出し入れ）
  }

  // ── リサイズドラッグ ────────────────────────────────────────────
  function onHandleDown(e) {
    e.preventDefault();
    e.stopPropagation();
    resizing  = true;
    resizeDir = e.currentTarget.dataset.dir;
    startX    = e.clientX;
    startW    = activeImg.getBoundingClientRect().width;
    document.addEventListener('mousemove', onMouseMove);
    document.addEventListener('mouseup',   onMouseUp);
  }

  function onMouseMove(e) {
    if (!resizing || !activeImg) return;
    var dx = e.clientX - startX;
    // 左側ハンドルは符号反転
    if (resizeDir === 'nw' || resizeDir === 'sw') dx = -dx;
    var newW = Math.max(40, startW + dx);
    activeImg.style.width  = Math.round(newW) + 'px';
    activeImg.style.height = 'auto';
    refreshOverlayPos();
    refreshLinkBarPos();
  }

  function onMouseUp() {
    if (!resizing) return;
    resizing = false;
    document.removeEventListener('mousemove', onMouseMove);
    document.removeEventListener('mouseup',   onMouseUp);
    quill.update();
  }

  // ── イベント登録 ────────────────────────────────────────────────
  root.addEventListener('click', function (e) {
    var target = e.target;
    // img 直接クリック
    if (target.tagName === 'IMG') {
      e.preventDefault();
      createOverlay(target);
      return;
    }
    // リンク付き img のクリック（a > img）
    if (target.tagName === 'A' && target.querySelector('img')) {
      e.preventDefault();
      createOverlay(target.querySelector('img'));
      return;
    }
    // 他の場所をクリック → 解除
    if (overlay && !overlay.contains(target) && !(linkBar && linkBar.contains(target))) {
      removeOverlay();
    }
  });

  // オーバーレイ外クリックで解除（document レベル）
  document.addEventListener('click', function (e) {
    if (!overlay) return;
    if (
      e.target === activeImg ||
      (overlay  && overlay.contains(e.target)) ||
      (linkBar  && linkBar.contains(e.target))
    ) return;
    // Quill エディタ内のクリックなら removeOverlay はroot のlistener が処理済み
    if (!root.contains(e.target)) removeOverlay();
  });

  // スクロール時に位置更新
  root.addEventListener('scroll', function () {
    refreshOverlayPos();
    refreshLinkBarPos();
  });

  // ── ユーティリティ ───────────────────────────────────────────────
  function makeBtn(text, bg, color) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = text;
    b.style.cssText =
      'background:' + bg + ';color:' + color + ';border:none;border-radius:5px;' +
      'padding:3px 9px;font-size:11px;font-weight:700;cursor:pointer;flex-shrink:0;';
    return b;
  }
}
