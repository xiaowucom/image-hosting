/* 图床前台 JS v1.2：拖拽 / 多图 / 粘贴上传 + 上传前预览 + 取消上传 + 灯箱 + 我的上传 + 批量远程拉取。零依赖。 */
(function () {
  var drop = document.getElementById('dropzone');
  var input = document.getElementById('fileInput');
  var bar = document.getElementById('progress');
  var fill = document.getElementById('progressFill');
  var result = document.getElementById('result');
  var urlInput = document.getElementById('remoteUrl');
  var urlBtn = document.getElementById('fetchBtn');
  var previewRow = document.getElementById('previewRow');
  var cancelBtn = document.getElementById('cancelBtn');
  var toastEl = document.getElementById('toast');
  var lightbox = document.getElementById('lightbox');
  var lightboxImg = document.getElementById('lightboxImg');
  var currentXhr = null;
  if (!drop) return;

  function toast(msg, ok) {
    if (!toastEl) return;
    toastEl.textContent = msg; toastEl.className = 'toast show' + (ok === false ? ' err' : '');
    clearTimeout(toastEl._t); toastEl._t = setTimeout(function () { toastEl.className = 'toast'; }, 2600);
  }

  function copyText(text, btn) {
    function done() { if (btn) { var t = btn.textContent; btn.textContent = '已复制 ✓'; setTimeout(function () { btn.textContent = t; }, 1200); } toast('已复制'); }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { fallback(); });
    } else { fallback(); }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch (e) { toast('复制失败，请手动复制', false); }
      document.body.removeChild(ta);
    }
  }

  function formats(u) {
    return {
      '直链': u,
      'Markdown': '![](' + u + ')',
      'HTML': '<img src="' + u + '" alt="">',
      'BBCode': '[img]' + u + '[/img]'
    };
  }

  function saveMyUpload(it) {
    if (!window.IMG_MY_UPLOADS) return;
    try {
      var list = JSON.parse(localStorage.getItem('imghost_my_uploads') || '[]');
      list = list.filter(function (x) { return x.id !== it.id; });
      list.unshift({ id: it.id, url: it.url, thumb_url: it.thumb_url || it.url, name: it.name, size: it.size });
      localStorage.setItem('imghost_my_uploads', JSON.stringify(list.slice(0, 50)));
      renderMyUploads();
    } catch (e) {}
  }

  function renderMyUploads() {
    var box = document.getElementById('myUploads');
    if (!box || !window.IMG_MY_UPLOADS) return;
    var list = [];
    try { list = JSON.parse(localStorage.getItem('imghost_my_uploads') || '[]'); } catch (e) {}
    box.innerHTML = '';
    if (!list.length) { box.innerHTML = '<p class="tip">还没有上传记录。</p>'; return; }
    list.forEach(function (it) {
      var div = document.createElement('div');
      div.className = 'item';
      div.innerHTML = '<img src="' + escapeHtml(it.thumb_url || it.url) + '" alt="">' +
        '<div class="meta">' + escapeHtml(it.name || '') + ' · ' + escapeHtml(it.size || '') + '</div><div class="links"></div>';
      var links = div.querySelector('.links');
      var f = formats(it.url);
      Object.keys(f).forEach(function (k) {
        var b = document.createElement('button');
        b.className = 'chip'; b.type = 'button'; b.textContent = '复制' + k;
        b.onclick = function () { copyText(f[k], b); };
        links.appendChild(b);
      });
      box.appendChild(div);
    });
  }

  function addItem(it) {
    var f = formats(it.url);
    var div = document.createElement('div');
    div.className = 'item';
    div.innerHTML = '<img src="' + escapeHtml(it.thumb_url || it.url) + '" alt="" style="cursor:zoom-in">' +
      '<div class="meta">' + escapeHtml(it.name || '') + ' · ' + escapeHtml(it.size || '') +
      (it.width ? ' · ' + it.width + '×' + it.height : '') + (it.duplicate ? ' · 已存在，直接返回原链接' : '') + '</div><div class="links"></div>';
    div.querySelector('img').addEventListener('click', function () { openLightbox(it); });
    var links = div.querySelector('.links');
    Object.keys(f).forEach(function (k) {
      var b = document.createElement('button');
      b.className = 'chip'; b.type = 'button'; b.textContent = '复制' + k;
      b.onclick = function () { copyText(f[k], b); };
      links.appendChild(b);
    });
    result.prepend(div);
    saveMyUpload(it);
  }

  function openLightbox(it) {
    if (!lightbox) return;
    lightboxImg.src = it.url;
    lightbox.style.display = 'flex';
    if (window.IMG_VIEWS_ENABLED && it.id) {
      fetch('view.php?id=' + it.id + '&beacon=1').catch(function () {});
    }
  }
  if (lightbox) lightbox.addEventListener('click', function () { lightbox.style.display = 'none'; });

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function showPreview(files) {
    if (!previewRow) return;
    previewRow.innerHTML = '';
    Array.prototype.forEach.call(files, function (f) {
      if (f.type.indexOf('image/') !== 0) return;
      var img = document.createElement('img');
      img.src = URL.createObjectURL(f);
      img.title = f.name;
      previewRow.appendChild(img);
    });
  }

  function uploadFiles(files) {
    files = Array.prototype.filter.call(files, function (f) { return f && f.type.indexOf('image/') === 0; });
    if (!files.length) { toast('请选择图片文件（JPG / PNG / GIF / WebP）', false); return; }
    if (files.length > (window.IMG_MAX_BATCH || 10)) { toast('一次最多上传 ' + (window.IMG_MAX_BATCH || 10) + ' 张', false); return; }
    showPreview(files);
    var fd = new FormData();
    files.forEach(function (f) { fd.append('file[]', f); });
    bar.style.display = 'block'; fill.style.width = '10%';
    if (cancelBtn) cancelBtn.style.display = 'inline-block';
    var xhr = new XMLHttpRequest();
    currentXhr = xhr;
    xhr.open('POST', 'api/upload.php', true);
    xhr.upload.onprogress = function (e) {
      if (e.lengthComputable) fill.style.width = Math.round(e.loaded / e.total * 100) + '%';
    };
    xhr.onload = function () {
      bar.style.display = 'none'; fill.style.width = '0';
      if (cancelBtn) cancelBtn.style.display = 'none';
      if (previewRow) previewRow.innerHTML = '';
      var res; try { res = JSON.parse(xhr.responseText); } catch (e) { toast('服务器返回异常，请检查 PHP 环境', false); return; }
      if (res.code !== 0 || !res.data || !res.data.items) { toast(res.msg || '上传失败', false); return; }
      res.data.items.forEach(addItem);
      toast(res.data.errors && res.data.errors.length ? '部分上传成功' : '上传成功');
      if (res.data.errors && res.data.errors.length) toast(res.data.errors.join('\n'), false);
    };
    xhr.onerror = function () { bar.style.display = 'none'; if (cancelBtn) cancelBtn.style.display = 'none'; toast('网络错误，上传失败', false); };
    xhr.onabort = function () { bar.style.display = 'none'; if (cancelBtn) cancelBtn.style.display = 'none'; toast('已取消上传'); };
    xhr.send(fd);
  }

  if (cancelBtn) cancelBtn.addEventListener('click', function () { if (currentXhr) currentXhr.abort(); });
  drop.addEventListener('click', function () { input.click(); });
  input.addEventListener('change', function () { uploadFiles(input.files); input.value = ''; });
  ['dragenter', 'dragover'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
  });
  ['dragleave', 'drop'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
  });
  drop.addEventListener('drop', function (e) { uploadFiles(e.dataTransfer.files); });
  document.addEventListener('paste', function (e) {
    var items = (e.clipboardData || window.clipboardData).items || [];
    var files = [];
    for (var i = 0; i < items.length; i++) {
      if (items[i].type.indexOf('image/') === 0) files.push(items[i].getAsFile());
    }
    if (files.length) { e.preventDefault(); uploadFiles(files); }
  });
  if (urlBtn) {
    urlBtn.addEventListener('click', function () {
      var raw = urlInput.value.trim();
      if (!raw) { toast('请先填写图片地址', false); return; }
      var fd = new FormData(); fd.append('urls', raw);
      fetch('api/fetch_url.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.code !== 0) { toast(res.msg || '拉取失败', false); return; }
          res.data.items.forEach(addItem);
          if (res.data.errors && res.data.errors.length) toast(res.data.errors.join('\n'), false);
          else toast('拉取成功');
          urlInput.value = '';
        })
        .catch(function () { toast('网络错误，拉取失败', false); });
    });
  }
  var clearBtn = document.getElementById('clearMyUploads');
  if (clearBtn) clearBtn.addEventListener('click', function () {
    try { localStorage.removeItem('imghost_my_uploads'); } catch (e) {}
    renderMyUploads(); toast('已清空上传记录');
  });
  renderMyUploads();
})();
