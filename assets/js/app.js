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
      list.unshift({ id: it.id, url: it.url, thumb_url: it.thumb_url || it.url, medium_url: it.medium_url || '', name: it.name, size: it.size });
      localStorage.setItem('imghost_my_uploads', JSON.stringify(list.slice(0, 50)));
      renderMyUploads();
    } catch (e) {}
  }

  /* v1.3.2：单条删除只删浏览器里的这条记录，服务器上的图不受影响（删图去后台） */
  function removeMyUpload(id) {
    if (!window.IMG_MY_UPLOADS) return;
    try {
      var list = JSON.parse(localStorage.getItem('imghost_my_uploads') || '[]');
      localStorage.setItem('imghost_my_uploads', JSON.stringify(list.filter(function (x) { return x.id !== id; })));
    } catch (e) {}
    renderMyUploads();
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
        '<div class="body"><div class="meta">' + escapeHtml(it.name || '') + ' · ' + escapeHtml(it.size || '') + '</div><div class="links"></div></div>' +
        '<button class="del" type="button">删除</button>';
      var links = div.querySelector('.links');
      var f = formats(it.url);
      Object.keys(f).forEach(function (k) {
        var b = document.createElement('button');
        b.className = 'chip'; b.type = 'button'; b.textContent = '复制' + k;
        b.onclick = function () { copyText(f[k], b); };
        links.appendChild(b);
      });
      div.querySelector('.del').onclick = function () { removeMyUpload(it.id); toast('已从记录中删除'); };
      box.appendChild(div);
    });
  }

  function addItem(it) {
    var f = formats(it.url);
    var div = document.createElement('div');
    div.className = 'item';
    div.innerHTML = '<img src="' + escapeHtml(it.thumb_url || it.url) + '" alt="" style="cursor:zoom-in">' +
      '<div class="body"><div class="meta">' + escapeHtml(it.name || '') + ' · ' + escapeHtml(it.size || '') +
      (it.width ? ' · ' + it.width + '×' + it.height : '') + (it.duplicate ? ' · 已存在，直接返回原链接' : '') + (it.pending ? ' · 待管理员审核，通过后公开' : '') + '</div><div class="links"></div></div>' +
      '<button class="del" type="button">删除</button>';
    div.querySelector('img').addEventListener('click', function () { openLightbox(it); });
    div.querySelector('.del').onclick = function () { removeMyUpload(it.id); div.remove(); toast('已从记录中删除'); };
    var links = div.querySelector('.links');
    Object.keys(f).forEach(function (k) {
      var b = document.createElement('button');
      b.className = 'chip'; b.type = 'button'; b.textContent = '复制' + k;
      b.onclick = function () { copyText(f[k], b); };
      links.appendChild(b);
    });
    if (it.medium_url) {
      var mb = document.createElement('button');
      mb.className = 'chip'; mb.type = 'button'; mb.textContent = '复制中图直链';
      mb.onclick = function () { copyText(it.medium_url, mb); };
      links.appendChild(mb);
      var mm = document.createElement('button');
      mm.className = 'chip'; mm.type = 'button'; mm.textContent = '复制中图 Markdown';
      mm.onclick = function () { copyText('![](' + it.medium_url + ')', mm); };
      links.appendChild(mm);
    }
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

  /* v1.3 上传前校验：逐张给原因，不合规的跳过、合规的继续传 */
  function precheckFiles(files) {
    var ok = [], bad = [];
    var maxSize = window.IMG_MAX_SIZE || 5242880;
    var maxText = window.IMG_MAX_SIZE_TEXT || '5 MB';
    Array.prototype.forEach.call(files, function (f) {
      if (!f) return;
      var name = f.name || '未命名文件';
      var isHeic = /\.hei[cf]$/i.test(name) || f.type === 'image/heic' || f.type === 'image/heif';
      if (isHeic) { bad.push(name + '：HEIC 格式不支持，请先转成 JPG 再传（手机相册里选“最兼容”导出，或用系统自带转换）'); return; }
      if (f.type.indexOf('image/') !== 0) { bad.push(name + '：不是图片文件，仅支持 JPG / PNG / GIF / WebP'); return; }
      if (f.size > maxSize) { bad.push(name + '：文件太大（' + (f.size / 1024 / 1024).toFixed(1) + ' MB），单张最大 ' + maxText); return; }
      ok.push(f);
    });
    return { ok: ok, bad: bad };
  }
  function showProgress(done, total, pct, label) {
    if (!bar) return;
    bar.style.display = 'block';
    fill.style.width = pct + '%';
    var t = document.getElementById('progressText');
    if (t) { t.style.display = 'block'; t.textContent = label || ('正在上传第 ' + (done + 1) + ' / ' + total + ' 张 · ' + pct + '%'); }
  }
  function hideProgress() {
    if (bar) { bar.style.display = 'none'; fill.style.width = '0'; }
    var t = document.getElementById('progressText');
    if (t) { t.style.display = 'none'; t.textContent = ''; }
    if (cancelBtn) cancelBtn.style.display = 'none';
  }
  /* v1.3：一张一张顺序传，单张网络失败自动重试 3 次，失败原因逐张显示 */
  function uploadFiles(files) {
    var checked = precheckFiles(files);
    if (checked.bad.length) toast(checked.bad.join('\n'), false);
    var queue = checked.ok;
    if (!queue.length) return;
    if (queue.length > (window.IMG_MAX_BATCH || 10)) { toast('一次最多上传 ' + (window.IMG_MAX_BATCH || 10) + ' 张', false); return; }
    showPreview(queue);
    if (cancelBtn) cancelBtn.style.display = 'inline-block';
    var done = 0, failed = 0, errors = checked.bad.slice();
    var cancelled = false;
    if (cancelBtn) cancelBtn.onclick = function () { cancelled = true; if (currentXhr) currentXhr.abort(); };
    function uploadOne(i) {
      if (cancelled) { hideProgress(); toast('已取消上传'); return; }
      if (i >= queue.length) {
        hideProgress();
        if (previewRow) previewRow.innerHTML = '';
        toast(failed ? '上传完成：成功 ' + (done - failed) + ' 张，失败 ' + failed + ' 张' : '上传成功', !failed);
        if (errors.length) toast(errors.join('\n'), false);
        refreshQuota();
        return;
      }
      var f = queue[i];
      var attempt = 0;
      function sendAttempt() {
        attempt++;
        var fd = new FormData();
        fd.append('file[]', f);
        var xhr = new XMLHttpRequest();
        currentXhr = xhr;
        xhr.open('POST', 'api/upload.php', true);
        xhr.upload.onprogress = function (e) {
          if (e.lengthComputable) {
            var pct = Math.round(((i + e.loaded / e.total) / queue.length) * 100);
            showProgress(i, queue.length, pct);
          }
        };
        xhr.onload = function () {
          var res; try { res = JSON.parse(xhr.responseText); } catch (e) { res = null; }
          if (!res) { return retryOrFail('服务器返回异常'); }
          if (res.code !== 0) { return failFile(res.msg || '上传失败'); }
          if (res.data && res.data.items) res.data.items.forEach(addItem);
          if (res.data && res.data.errors) res.data.errors.forEach(function (m) { errors.push(f.name + '：' + m); failed++; });
          done++;
          uploadOne(i + 1);
        };
        xhr.onerror = function () { retryOrFail('网络错误'); };
        xhr.onabort = function () {
          if (cancelled) { hideProgress(); toast('已取消上传'); return; }
          retryOrFail('网络中断');
        };
        xhr.send(fd);
        function retryOrFail(msg) {
          if (attempt < 3 && !cancelled) {
            showProgress(i, queue.length, Math.round(i / queue.length * 100), '网络不稳，正在重试第 ' + (attempt + 1) + ' 次：' + f.name);
            setTimeout(sendAttempt, 1000);
          } else {
            failFile(msg);
          }
        }
        function failFile(msg) {
          errors.push(f.name + '：' + msg);
          failed++;
          done++;
          uploadOne(i + 1);
        }
      }
      sendAttempt();
    }
    uploadOne(0);
  }
  /* v1.3：文件夹拖拽上传（webkitGetAsEntry 递归读目录，不支持的浏览器退回文件列表） */
  function collectDroppedFiles(dt, cb) {
    var items = dt.items ? Array.prototype.slice.call(dt.items) : [];
    var entries = [];
    items.forEach(function (item) {
      if (item.webkitGetAsEntry) { var en = item.webkitGetAsEntry(); if (en) entries.push(en); }
    });
    if (!entries.length) { cb(dt.files); return; }
    var out = [];
    var pending = entries.length;
    function walk(entry, done) {
      if (entry.isFile) {
        entry.file(function (f) { out.push(f); done(); }, function () { done(); });
      } else if (entry.isDirectory) {
        var reader = entry.createReader();
        var batch = [];
        (function readBatch() {
          reader.readEntries(function (res) {
            if (!res.length) {
              if (!batch.length) return done();
              var left = batch.length;
              batch.forEach(function (e) { walk(e, function () { if (--left === 0) done(); }); });
              return;
            }
            batch = batch.concat(res);
            readBatch();
          }, function () { done(); });
        })();
      } else { done(); }
    }
    entries.forEach(function (en) { walk(en, function () { if (--pending === 0) cb(out); }); });
  }
  /* v1.3：上传页显示剩余空间 */
  function refreshQuota() {
    var el = document.getElementById('quotaInfo');
    if (!el) return;
    fetch('api/quota.php').then(function (r) { return r.json(); }).then(function (res) {
      if (res.code !== 0 || !res.data) { el.textContent = ''; return; }
      var usedText = res.data.used_mb + ' MB';
      el.textContent = res.data.quota_mb > 0
        ? '已用 ' + usedText + ' / 配额 ' + res.data.quota_mb + ' MB，剩余 ' + res.data.remaining_mb + ' MB'
        : '已用 ' + usedText + '（存储不限量）';
    }).catch(function () {});
  }

  drop.addEventListener('click', function () { input.click(); });
  input.addEventListener('change', function () { uploadFiles(input.files); input.value = ''; });
  var folderInput = document.getElementById('folderInput');
  var folderBtn = document.getElementById('folderBtn');
  if (folderBtn && folderInput) {
    folderBtn.addEventListener('click', function () { folderInput.click(); });
    folderInput.addEventListener('change', function () { uploadFiles(folderInput.files); folderInput.value = ''; });
  }
  ['dragenter', 'dragover'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
  });
  ['dragleave', 'drop'].forEach(function (ev) {
    drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
  });
  drop.addEventListener('drop', function (e) { collectDroppedFiles(e.dataTransfer, uploadFiles); });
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
  refreshQuota();
})();
