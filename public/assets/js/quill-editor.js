/**
 * quill-editor.js
 * Quill エディタ共通モジュール（お知らせ・マガジン・固定ページで共用）
 *
 * 使い方:
 *   initQuillEditor({
 *     editorId:      'editor-div-id',
 *     formId:        'form-id',
 *     hiddenBodyId:  'body-hidden-input-id',
 *     hiddenDeltaId: 'delta-hidden-input-id',
 *     adminBase:     '/admin',       // メディアピッカー用
 *     initialDelta:  '{"ops":[...]}' // JSON文字列 or null
 *     initialBody:   '<p>...</p>'    // フォールバック用HTML
 *     placeholder:   '本文を入力...',
 *     toolbarOptions: null,          // nullで標準ツールバー
 *   });
 */
function initQuillEditor(cfg) {
  var defaultToolbar = [
    [{ header: [2, 3, false] }],
    ['bold', 'italic', 'underline', 'strike'],
    [{ color: [] }, { background: [] }],
    [{ list: 'ordered' }, { list: 'bullet' }],
    [{ align: [] }],
    ['blockquote', 'code-block'],
    ['link', 'image'],
    ['clean'],
  ];

  var quill = new Quill('#' + cfg.editorId, {
    theme: 'snow',
    placeholder: cfg.placeholder || '本文を入力...',
    modules: {
      toolbar: {
        container: cfg.toolbarOptions || defaultToolbar,
        handlers: {
          image: function () {
            _quillOpenMediaPicker(quill, cfg.adminBase || '');
          },
        },
      },
    },
  });

  // ── 初期コンテンツ復元 ──────────────────────────────────────────
  if (cfg.initialDelta) {
    try {
      quill.setContents(JSON.parse(cfg.initialDelta));
    } catch (e) {
      if (cfg.initialBody) {
        quill.clipboard.dangerouslyPasteHTML(cfg.initialBody);
      }
    }
  } else if (cfg.initialBody) {
    quill.clipboard.dangerouslyPasteHTML(cfg.initialBody);
  }

  // ── フォーム送信前に hidden inputs へコピー ─────────────────────
  var form = document.getElementById(cfg.formId);
  if (form) {
    form.addEventListener('submit', function () {
      var html = quill.root.innerHTML;
      var bodyEl  = document.getElementById(cfg.hiddenBodyId);
      var deltaEl = document.getElementById(cfg.hiddenDeltaId);
      if (bodyEl)  bodyEl.value  = (html === '<p><br></p>') ? '' : html;
      if (deltaEl) deltaEl.value = JSON.stringify(quill.getContents());
    });
  }

  return quill;
}

// ── メディアライブラリ ピッカー ────────────────────────────────────

function _quillOpenMediaPicker(quill, adminBase) {
  var modal = document.getElementById('_quill-media-modal');
  if (!modal) {
    modal = _quillBuildModal(adminBase);
    document.body.appendChild(modal);
  }
  modal._quill = quill;
  modal.classList.remove('hidden');

  if (!modal._loaded) {
    _quillLoadMedia(modal, adminBase);
  }
}

function _quillBuildModal(adminBase) {
  var el = document.createElement('div');
  el.id = '_quill-media-modal';
  el.className = 'hidden fixed inset-0 z-[9999] flex flex-col';
  el.style.background = 'rgba(15,23,42,0.5)';
  el.style.backdropFilter = 'blur(4px)';
  el.innerHTML =
    '<div style="display:flex;align-items:center;justify-content:space-between;background:#fff;padding:16px 24px;border-bottom:1px solid #e2e8f0;flex-shrink:0">' +
      '<span style="font-weight:700;font-size:18px">画像を選択</span>' +
      '<button id="_qm-close" style="color:#94a3b8;background:none;border:none;cursor:pointer;font-size:20px;line-height:1">✕</button>' +
    '</div>' +
    '<div id="_qm-body" style="flex:1;overflow-y:auto;padding:24px">' +
      '<div id="_qm-loading" style="text-align:center;padding:64px 0;color:#94a3b8">読み込み中...</div>' +
      '<div id="_qm-grid" class="hidden" style="display:none;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:12px"></div>' +
      '<div id="_qm-empty" style="display:none;text-align:center;padding:64px 0;color:#94a3b8">画像がありません</div>' +
    '</div>' +
    '<div style="background:#fff;border-top:1px solid #e2e8f0;padding:12px 24px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0">' +
      '<span id="_qm-count" style="color:#94a3b8;font-size:14px"></span>' +
      '<div style="display:flex;gap:12px;align-items:center">' +
        '<button id="_qm-cancel" style="color:#64748b;background:none;border:none;cursor:pointer;font-size:14px">キャンセル</button>' +
        '<a href="' + adminBase + '/media" target="_blank" style="color:#0891b2;font-size:14px;text-decoration:none">メディアライブラリ ↗</a>' +
      '</div>' +
    '</div>';

  el.querySelector('#_qm-close').onclick  = function () { el.classList.add('hidden'); };
  el.querySelector('#_qm-cancel').onclick = function () { el.classList.add('hidden'); };
  el.onclick = function (e) { if (e.target === el) el.classList.add('hidden'); };

  return el;
}

function _quillLoadMedia(modal, adminBase) {
  fetch(adminBase + '/media/api?type=image')
    .then(function (r) { return r.json(); })
    .then(function (data) {
      var items   = data.items || [];
      var loading = document.getElementById('_qm-loading');
      var grid    = document.getElementById('_qm-grid');
      var empty   = document.getElementById('_qm-empty');
      var count   = document.getElementById('_qm-count');

      if (loading) loading.style.display = 'none';

      if (items.length === 0) {
        if (empty) empty.style.display = 'block';
        return;
      }

      if (count) count.textContent = items.length + '枚の画像';
      items.forEach(function (item) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.title = item.original_filename;
        btn.style.cssText = 'aspect-ratio:1;overflow:hidden;border-radius:8px;border:2px solid #e2e8f0;cursor:pointer;background:#f1f5f9;padding:0;transition:border-color .15s';
        btn.onmouseover = function () { btn.style.borderColor = '#0891b2'; };
        btn.onmouseout  = function () { btn.style.borderColor = '#e2e8f0'; };
        btn.innerHTML = '<img src="' + (item.thumb_url || item.public_url) + '" alt="' + (item.alt_text || '') + '" style="width:100%;height:100%;object-fit:cover;display:block">';
        btn.onclick = function () {
          var q = modal._quill;
          if (q) {
            var range = q.getSelection(true);
            q.insertEmbed(range ? range.index : 0, 'image', item.public_url);
            if (range) q.setSelection(range.index + 1);
          }
          modal.classList.add('hidden');
        };
        if (grid) grid.appendChild(btn);
      });

      if (grid) { grid.style.display = 'grid'; }
      modal._loaded = true;
    })
    .catch(function (e) { console.error('Quill media load error:', e); });
}
