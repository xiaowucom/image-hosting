/* 图床前台 JS：拖拽 / 多图 / 粘贴上传 + 一键复制多种外链格式。零依赖。 */
(function () {
  var drop = document.getElementById('dropzone');
  var input = document.getElementById('fileInput');
  var bar = document.getElementById('progress');
  var fill = document.getElementById('progressFill');
  var result = document.getElementById('result');
  var urlInput = document.getElementById('remoteUrl');
  var urlBtn = document.getElementById('fetchBtn');
  if (!drop) return;

  function copyText(text, btn) {
    function done() { if (btn) { var t = btn.textContent; btn.textContent = '已复制 ✓'; setTimeout(function () { btn.textContent = t; }, 1200); } }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { fallback(); });
    } else { fallback(); }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch (e) { alert('复制失败，请手动复制：' + text); }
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

  function addItem(it) {
    var f = formats(it.url);
    var div = document.createElement('div');
    div.className = 'item';
    div.innerHTML = '<img src="' + (it.thumb_url || it.url) + '" alt="">' +
      '<div class="meta">' + escapeHtml(it.name || '') + ' · ' + escapeHtml(it.size || '') +
      (it.width ? ' · ' + it.width + '×' + it.height : '') + '</div><div class="links"></div>';
    var links = div.querySelector('.links');
    Object.keys(f).forEach(function (k) {
      var b = document.createElement('button');
      b.className = 'chip'; b.type = 'button'; b.textContent = '复制' + k;
      b.onclick = function () { copyText(f[k], b); };
      links.appendChild(b);
    });
    result.prepend(div);
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function uploadFiles(files) {
    files = Array.prototype.filter.call(files, function (f) { return f && f.type.indexOf('image/') === 0; });
    if (!files.length) { alert('请选择图片文件（JPG / PNG / GIF / WebP）'); return; }
    if (files.length > 10) { alert('一次最多上传 10 张'); return; }
    var fd = new FormData();
    files.forEach(function (f) { fd.append('file[]', f); });
    bar.style.display = 'block'; fill.style.width = '10%';
    var xhr = new XMLHttpRequest();
    xhr.open('POST', 'api/upload.php', true);
    xhr.upload.onprogress = function (e) {
      if (e.lengthComputable) fill.style.width = Math.round(e.loaded / e.total * 100) + '%';
    };
    xhr.onload = function () {
      bar.style.display = 'none'; fill.style.width = '0';
      var res; try { res = JSON.parse(xhr.responseText); } catch (e) { alert('服务器返回异常，请检查 PHP 环境'); return; }
      if (res.code !== 0 || !res.data || !res.data.items) { alert(res.msg || '上传失败'); return; }
      res.data.items.forEach(addItem);
      if (res.data.errors && res.data.errors.length) alert(res.data.errors.join('\n'));
    };
    xhr.onerror = function () { bar.style.display = 'none'; alert('网络错误，上传失败'); };
    xhr.send(fd);
  }

  drop.addEventListener('click', function () { input.click(); });
  input.addEventListener('change', function () { uploadFiles(input.files); input.value = ''; });
  ['dragenter', 'dragover'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
  });
  ['dragleave', 'drop'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
  });
  drop.addEventListener('drop', function (e) { uploadFiles(e.dataTransfer.files); });
  // Ctrl+V 粘贴上传
  document.addEventListener('paste', function (e) {
    var items = (e.clipboardData || window.clipboardData).items || [];
    var files = [];
    for (var i = 0; i < items.length; i++) {
      if (items[i].type.indexOf('image/') === 0) files.push(items[i].getAsFile());
    }
    if (files.length) { e.preventDefault(); uploadFiles(files); }
  });
  // URL 远程上传
  if (urlBtn) {
    urlBtn.addEventListener('click', function () {
      var u = urlInput.value.trim();
      if (!u) { alert('请先填写图片地址'); return; }
      var fd = new FormData(); fd.append('url', u);
      fetch('api/fetch_url.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.code !== 0) { alert(res.msg || '拉取失败'); return; }
          res.data.items.forEach(addItem);
          urlInput.value = '';
        })
        .catch(function () { alert('网络错误，拉取失败'); });
    });
  }
})();
