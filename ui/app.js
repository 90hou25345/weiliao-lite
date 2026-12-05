/* LAN 微信式前台交互：轻量，不依赖 jQuery */
(function () {
    'use strict';

    var API = './ui/api.php';

    function toast(msg) {
        var old = document.querySelector('.wx-toast');
        if (old) old.remove();
        var d = document.createElement('div');
        d.className = 'wx-toast';
        d.textContent = msg;
        document.body.appendChild(d);
        setTimeout(function () {
            d.remove();
        }, 1800);
    }
    window.wxToast = toast;

    function post(action, data) {
        var body = new URLSearchParams();
        body.set('act', action);
        Object.keys(data || {}).forEach(function (k) {
            body.set(k, data[k]);
        });
        return fetch(API, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
            body: body.toString()
        }).then(function (r) {
            return r.json();
        });
    }

    /* ---------- 点赞 ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-like]');
        if (!btn) return;
        e.preventDefault();
        var cid = btn.getAttribute('data-like');
        btn.disabled = true;
        post('like', { cid: cid }).then(function (res) {
            btn.disabled = false;
            if (!res.ok) {
                if (res.need_login) {
                    toast('先登录才能点赞');
                    return;
                }
                toast(res.msg || '操作失败');
                return;
            }
            btn.classList.toggle('liked', !!res.liked);
            var cnt = btn.querySelector('.cnt');
            if (cnt) cnt.textContent = res.count > 0 ? res.count : '';
            var box = document.querySelector('[data-likers="' + cid + '"]');
            if (box && res.names_text !== undefined) {
                box.textContent = res.names_text;
            }
        }).catch(function () {
            btn.disabled = false;
            toast('网络不给力');
        });
    });

    /* ---------- 评论 ---------- */
    document.addEventListener('submit', function (e) {
        var f = e.target.closest('[data-comment]');
        if (!f) return;
        e.preventDefault();
        var cid = f.getAttribute('data-comment');
        var input = f.querySelector('input[name="text"], textarea[name="text"]');
        var text = (input.value || '').trim();
        if (!text) return;
        post('comment', { cid: cid, text: text }).then(function (res) {
            if (!res.ok) {
                if (res.need_login) {
                    toast('先登录才能评论');
                    return;
                }
                toast(res.msg || '发送失败');
                return;
            }
            input.value = '';
            var list = document.querySelector('[data-comments="' + cid + '"]');
            if (list && res.html) {
                list.insertAdjacentHTML('beforeend', res.html);
            }
            if (res.audited === false) toast('评论已提交，等审核后显示');
            else toast('已发送');
        }).catch(function () {
            toast('网络不给力');
        });
    });

    /* ---------- 看图 ---------- */
    document.addEventListener('click', function (e) {
        var img = e.target.closest('.wx-imgs img, .wx-single-img');
        if (!img) return;
        e.preventDefault();
        var box = document.createElement('div');
        box.className = 'wx-viewer';
        var big = document.createElement('img');
        big.src = img.getAttribute('data-big') || img.src;
        box.appendChild(big);
        box.addEventListener('click', function () {
            box.remove();
        });
        document.body.appendChild(box);
    });

    /* ---------- 发布页：选图预览 ---------- */
    var picker = document.getElementById('wxFiles');
    if (picker) {
        picker.addEventListener('change', function () {
            var box = document.getElementById('wxPicks');
            var files = picker.files;
            var limit = 9;
            if (files.length > limit) toast('最多 9 张');
            var shown = box.querySelectorAll('.wx-pick').length;
            for (var i = 0; i < files.length && shown + i < limit; i++) {
                (function (file) {
                    if (!/^image\//.test(file.type)) {
                        toast('只能选图片');
                        return;
                    }
                    var url = URL.createObjectURL(file);
                    var d = document.createElement('div');
                    d.className = 'wx-pick';
                    d.innerHTML = '<img src="' + url + '" alt=""><button type="button" class="del">×</button>';
                    d.querySelector('.del').addEventListener('click', function () {
                        d.remove();
                        syncCount();
                    });
                    box.insertBefore(d, document.getElementById('wxAddWrap'));
                    syncCount();
                })(files[i]);
            }
        });
    }

    function syncCount() {
        var box = document.getElementById('wxPicks');
        if (!box) return;
        var n = box.querySelectorAll('.wx-pick').length;
        var hint = document.getElementById('wxPickHint');
        if (hint) hint.textContent = n > 0 ? n + '/9' : '';
    }

    /* ---------- 深色模式 ---------- */
    document.addEventListener('click', function (e) {
        var sw = e.target.closest('[data-dark]');
        if (!sw) return;
        var on = sw.classList.toggle('on');
        document.cookie = 'dark_theme=' + (on ? 'dark-theme' : 'root') + '; path=/; max-age=31536000';
        document.body.classList.toggle('dark', on);
    });

    /* ---------- 会话页滚到底 ---------- */
    var chat = document.querySelector('.wx-chat');
    if (chat) {
        window.scrollTo(0, document.body.scrollHeight);
    }

    /* ---------- 聊天输入栏：表情 / 拍照 / 相册 / 文件 / 语音 ---------- */
    (function chatbar() {
        var form = document.getElementById('wxForm');
        if (!form) return;

        var text = document.getElementById('wxText');
        var act = document.getElementById('wxAct');
        var kind = document.getElementById('wxKind');
        var send = document.getElementById('wxSend');
        var hold = document.getElementById('wxHold');
        var voiceBtn = document.getElementById('wxVoiceBtn');
        var emoPanel = document.getElementById('wxEmojiPanel');
        var plusPanel = document.getElementById('wxPlusPanel');
        var recBox = document.getElementById('wxRec');
        var recT = document.getElementById('wxRecT');

        function toBottom() {
            window.scrollTo(0, document.body.scrollHeight);
        }

        function closePanels(keep, stay) {
            if (emoPanel && emoPanel !== keep) emoPanel.hidden = true;
            if (plusPanel && plusPanel !== keep) plusPanel.hidden = true;
            if (!stay) toBottom();
        }

        /* 点空白处收起面板 */
        document.addEventListener('click', function (e) {
            if (e.target.closest('#wxEmojiPanel') || e.target.closest('#wxPlusPanel')) return;
            if (e.target.closest('#wxEmojiBtn') || e.target.closest('#wxPlusBtn')) return;
            if (emoPanel && !emoPanel.hidden) emoPanel.hidden = true;
            if (plusPanel && !plusPanel.hidden) plusPanel.hidden = true;
        });

        /* 表情 */
        var emoBtn = document.getElementById('wxEmojiBtn');
        if (emoBtn && emoPanel) {
            emoBtn.addEventListener('click', function () {
                var willOpen = emoPanel.hidden;
                closePanels(null);
                emoPanel.hidden = !willOpen;
                if (willOpen) text.blur();
                toBottom();
            });
            emoPanel.addEventListener('click', function (e) {
                var sp = e.target.closest('.wx-emo');
                if (sp) {
                    insert(text, sp.getAttribute('data-e') || sp.textContent);
                    return;
                }
                if (e.target.closest('#wxEmoBack')) {
                    var v = text.value;
                    text.value = v.slice(0, -1);
                }
            });
        }

        function insert(el, str) {
            var s = el.selectionStart, e = el.selectionEnd;
            var v = el.value;
            if (typeof s !== 'number') {
                el.value = v + str;
            } else {
                el.value = v.slice(0, s) + str + v.slice(e);
                el.setSelectionRange(s + str.length, s + str.length);
            }
            el.focus();
        }

        /* 更多：相册 / 拍照 / 文件 */
        var plusBtn = document.getElementById('wxPlusBtn');
        if (plusBtn && plusPanel) {
            plusBtn.addEventListener('click', function () {
                var willOpen = plusPanel.hidden;
                closePanels(null);
                plusPanel.hidden = !willOpen;
                toBottom();
            });
            plusPanel.addEventListener('click', function (e) {
                var it = e.target.closest('.wx-plus-i');
                if (!it) return;
                var pick = it.getAttribute('data-pick');
                if (pick === 'loc') {
                    closePanels(null);
                    shareLoc();
                    return;
                }
                var input = document.getElementById(pick === 'cam' ? 'wxCamPick' : pick === 'video' ? 'wxVideoPick' : pick === 'file' ? 'wxFilePick' : 'wxImgPick');
                if (input) input.click();
            });
        }

        /* ---- 图片/文件/语音统一走 AJAX 上传：同一表单里多个 file 输入会被浏览器互相覆盖 ---- */
        function showErr(msg) {
            var old = document.getElementById('wxErr');
            if (old && old.parentNode) old.parentNode.removeChild(old);
            var d = document.createElement('div');
            d.className = 'wx-err';
            d.id = 'wxErr';
            d.textContent = msg;
            if (form.parentNode) form.parentNode.insertBefore(d, form); else toast(msg);
            setTimeout(function () { if (d.parentNode) d.parentNode.removeChild(d); }, 4200);
        }

        /* 上传浮层：显示百分比，别让用户只看到"上传中"然后干等 */
        function showUp() {
            var el = document.getElementById('wxUp');
            if (!el) {
                el = document.createElement('div');
                el.id = 'wxUp';
                el.className = 'wx-up';
                el.textContent = '上传中 0%';
                document.body.appendChild(el);
            }
            el.hidden = false;
            return {
                set: function (p) { el.textContent = p >= 100 ? '处理中…' : ('上传中 ' + p + '%'); },
                fail: function (msg) { el.textContent = msg; setTimeout(function () { el.hidden = true; }, 2600); },
                hide: function () { el.hidden = true; }
            };
        }

        function upload(kindName, blob, name, dur) {
            var fd = new FormData();
            fd.append('act', 'media');
            fd.append('ajax', '1');
            fd.append('kind', kindName);
            if (dur) fd.append('dur', String(dur));
            fd.append('f', blob, name);

            var up = showUp();
            var xhr = new XMLHttpRequest();
            xhr.open('POST', location.pathname + location.search, true);
            xhr.withCredentials = true;
            xhr.timeout = 180000;
            xhr.upload.onprogress = function (e) {
                if (e.lengthComputable) up.set(Math.round(e.loaded / e.total * 100));
            };
            xhr.onload = function () {
                up.hide();
                if (xhr.status === 413) { showErr('文件太大，服务器不收'); return; }
                var d = null;
                try { d = JSON.parse(xhr.responseText); } catch (err) { d = null; }
                if (d && d.ok) { location.reload(); return; }
                showErr((d && d.err) || ('上传失败（HTTP ' + xhr.status + '）'));
            };
            xhr.onerror = function () { up.hide(); showErr('网络断了，再试一次'); };
            xhr.ontimeout = function () { up.hide(); showErr('上传超时了，换个网络再试'); };
            xhr.send(fd);
        }

        /* 发位置：拿当前坐标，走 act=loc */
        function shareLoc() {
            if (!navigator.geolocation) { toast('这个浏览器不支持定位'); return; }
            toast('正在定位…');
            navigator.geolocation.getCurrentPosition(function (pos) {
                var fd = new FormData();
                fd.append('act', 'loc');
                fd.append('ajax', '1');
                fd.append('lat', String(pos.coords.latitude));
                fd.append('lng', String(pos.coords.longitude));
                fetch(location.pathname + location.search, {
                    method: 'POST', body: fd, credentials: 'same-origin'
                }).then(function (r) {
                    return r.text();
                }).then(function (t) {
                    var d = null;
                    try { d = JSON.parse(t); } catch (err) { d = null; }
                    if (d && d.ok) { location.reload(); return; }
                    showErr((d && d.err) || '位置没发出去');
                }).catch(function () {
                    showErr('网络断了，再试一次');
                });
            }, function (err) {
                toast(err && err.code === 1 ? '没给定位权限，去浏览器设置里允许一下' : '定位失败，到开阔点的地方再试');
            }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
        }

        /* 手机照片动辄 5MB，先等比压到 1600px 再传，绕过虚拟主机常见的 2M 上限 */
        function shrink(file, cb) {
            if (!/^image\//.test(file.type || '') || file.size < 1600 * 1024) { cb(file, file.name); return; }
            var url = URL.createObjectURL(file), img = new Image();
            img.onload = function () {
                var max = 1600, w = img.naturalWidth, h = img.naturalHeight;
                if (w > max || h > max) {
                    var s = max / Math.max(w, h);
                    w = Math.round(w * s);
                    h = Math.round(h * s);
                }
                var cv = document.createElement('canvas');
                cv.width = w;
                cv.height = h;
                cv.getContext('2d').drawImage(img, 0, 0, w, h);
                URL.revokeObjectURL(url);
                cv.toBlob(function (b) {
                    if (!b) { cb(file, file.name); return; }
                    cb(b, (file.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg');
                }, 'image/jpeg', 0.82);
            };
            img.onerror = function () { URL.revokeObjectURL(url); cb(file, file.name); };
            img.src = url;
        }

        ['wxImgPick', 'wxCamPick', 'wxVideoPick', 'wxFilePick'].forEach(function (id) {
            var input = document.getElementById(id);
            if (!input) return;
            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                if (!file) return;
                closePanels(null);
                if (id === 'wxFilePick') {
                    upload('file', file, file.name || 'file');
                } else if (id === 'wxVideoPick') {
                    if (file.size > 20 * 1024 * 1024) { showErr('视频超过 20MB，先剪短一点'); return; }
                    upload('video', file, file.name || 'video.mp4');
                } else {
                    shrink(file, function (b, nm) { upload('image', b, nm || 'photo.jpg'); });
                }
                try { input.value = ''; } catch (err) { }
            });
        });

        if (text) {
            text.addEventListener('focus', function () {
                closePanels(null);
            });
        }

        /* 语音模式 */
        var voiceMode = false;
        if (voiceBtn && hold) {
            voiceBtn.addEventListener('click', function () {
                voiceMode = !voiceMode;
                hold.hidden = !voiceMode;
                if (text) text.hidden = voiceMode;
                if (send) send.hidden = voiceMode;
                closePanels(null);
                if (!voiceMode && text) text.focus();
            });
        }

        var recorder = null, chunks = [], t0 = 0, tick = null, canceled = false, startY = 0, pendingStop = false;

        function pickMime() {
            if (!window.MediaRecorder) return '';
            var list = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'];
            for (var i = 0; i < list.length; i++) {
                try {
                    if (MediaRecorder.isTypeSupported(list[i])) return list[i];
                } catch (err) { }
            }
            return '';
        }

        function startRec() {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
                toast('这个浏览器不支持录音');
                return;
            }
            canceled = false;
            pendingStop = false;
            navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
                var mime = pickMime();
                try {
                    recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
                } catch (err) {
                    recorder = new MediaRecorder(stream);
                }
                chunks = [];
                recorder.ondataavailable = function (ev) {
                    if (ev.data && ev.data.size) chunks.push(ev.data);
                };
                recorder.onstop = function () {
                    stream.getTracks().forEach(function (t) { t.stop(); });
                    var secs = Math.round((Date.now() - t0) / 1000);
                    if (tick) { clearInterval(tick); tick = null; }
                    if (recBox) recBox.hidden = true;
                    if (hold) hold.classList.remove('on');
                    if (canceled) return;
                    if (secs < 1) { toast('说话时间太短'); return; }
                    var type = (chunks[0] && chunks[0].type) || mime || 'audio/webm';
                    var ext = /mp4/.test(type) ? 'm4a' : /ogg/.test(type) ? 'ogg' : 'webm';
                    var blob = new Blob(chunks, { type: type });
                    upload('voice', blob, 'voice.' + ext, secs);
                };
                recorder.start();
                t0 = Date.now();
                if (hold) hold.classList.add('on');
                if (recBox) recBox.hidden = false;
                tick = setInterval(function () {
                    if (recT) recT.textContent = ((Date.now() - t0) / 1000).toFixed(1) + '"';
                }, 100);
                if (pendingStop) {
                    pendingStop = false;
                    setTimeout(function () {
                        try { recorder.stop(); } catch (err) { }
                    }, 60);
                }
            }).catch(function () {
                toast('没有麦克风权限');
            });
        }

        if (hold) {
            hold.addEventListener('pointerdown', function (e) {
                e.preventDefault();
                startY = e.clientY || 0;
                startRec();
            });
            hold.addEventListener('pointermove', function (e) {
                if (!recorder) return;
                if ((startY - (e.clientY || 0)) > 50) canceled = true;
            });
            var stop = function () {
                if (!recorder) {
                    // 还没拿到麦克风就松手了：等它启动后立刻收尾，别让麦克风一直开着
                    pendingStop = true;
                    return;
                }
                if (recorder.state === 'inactive') return;
                try { recorder.stop(); } catch (err) { }
                recorder = null;
            };
            hold.addEventListener('pointerup', stop);
            hold.addEventListener('pointercancel', function () {
                canceled = true;
                stop();
            });
        }

        /* 语音气泡播放 */
        var audio = new Audio();
        audio.addEventListener('ended', function () {
            var p = document.querySelector('.wx-bub-voice.playing');
            if (p) p.classList.remove('playing');
        });
        document.addEventListener('click', function (e) {
            var v = e.target.closest('.wx-bub-voice');
            if (!v) return;
            var src = v.getAttribute('data-src');
            if (!src) return;
            document.querySelectorAll('.wx-bub-voice.playing').forEach(function (x) { x.classList.remove('playing'); });
            if (audio.src && audio.src.indexOf(src) !== -1 && !audio.paused) {
                audio.pause();
                return;
            }
            audio.src = src;
            audio.play().catch(function () { toast('播放失败'); });
            v.classList.add('playing');
            /* 对方发的语音：真点开听了才算已读，红点顺手抹掉 */
            var vid = v.getAttribute('data-vid');
            var dot = v.parentNode ? v.parentNode.querySelector('.wx-vdot') : null;
            if (vid && dot) {
                dot.remove();
                var box = document.getElementById('wxChat');
                var who = box ? box.getAttribute('data-peer') : '';
                fetch('./msg.php?u=' + encodeURIComponent(who || ''), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                    body: 'act=voice_read&id=' + encodeURIComponent(vid)
                }).catch(function () { });
            }
        });
    })();
    /* ---------- 3 秒轮询：新消息自动落到聊天里，不整页刷新 ---------- */
    (function polling() {
        var chat = document.getElementById('wxChat');
        if (!chat) return;
        var peer = chat.getAttribute('data-peer') || '';
        if (!peer) return;
        var kind = chat.getAttribute('data-kind') || 'chat';

        var last = parseInt(chat.getAttribute('data-last') || '0', 10);
        var day = chat.getAttribute('data-day') || '';
        var base = (kind === 'group')
            ? ('./group.php?g=' + encodeURIComponent(peer) + '&ajax=1')
            : ('./msg.php?u=' + encodeURIComponent(peer) + '&ajax=1');
        var busy = false;

        function nearBottom() {
            return (document.documentElement.scrollHeight - window.scrollY - window.innerHeight) < 140;
        }

        function tick() {
            if (busy || document.hidden) return;
            busy = true;
            fetch(base + '&since=' + last + '&day=' + encodeURIComponent(day), {
                credentials: 'same-origin',
                cache: 'no-store'
            }).then(function (r) {
                return r.json();
            }).then(function (d) {
                busy = false;
                if (!d || !d.ok) return;
                /* 有消息到期自焚被服务器删掉了：整页刷一次，让它们从屏幕上真的消失 */
                if (d.purge) {
                    setTimeout(function () { window.location.reload(); }, 260);
                    return;
                }
                /* 对方刚撤回的：就地换成灰字，不刷新 */
                if (d.revoked && window.wxApplyRevoked) {
                    window.wxApplyRevoked(d.revoked);
                }
                var items = d.items || [];
                last = d.last || last;
                if (!items.length) return;

                var goBottom = nearBottom();
                var empty = chat.querySelector('.wx-empty');
                if (empty && empty.parentNode) empty.parentNode.removeChild(empty);

                for (var i = 0; i < items.length; i++) {
                    if (items[i].day) {
                        var tm = document.createElement('div');
                        tm.className = 'wx-bubble-tm';
                        tm.textContent = items[i].day;
                        chat.appendChild(tm);
                    }
                    if (items[i].date) day = items[i].date;
                    var tmp = document.createElement('div');
                    tmp.innerHTML = items[i].html;
                    if (tmp.firstElementChild) chat.appendChild(tmp.firstElementChild);
                }
                if (goBottom) setTimeout(function () { window.scrollTo(0, document.body.scrollHeight); }, 80);
            }).catch(function () {
                busy = false;
            });
        }

        setInterval(tick, 3000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) tick();
        });
        setTimeout(tick, 1200);

        /* 对方撤回的消息：把屏幕上还挂着的那条就地换成灰字 */
        window.wxApplyRevoked = function (list) {
            if (!list || !list.length) return;
            for (var i = 0; i < list.length; i++) {
                window.wxMarkRevoked(list[i].id, list[i].mine);
            }
        };
    })();

    /* ---------- 撤回：长按自己发的气泡 ---------- */
    (function revoke() {
        var chat = document.getElementById('wxChat');
        if (!chat) return;
        var peer = chat.getAttribute('data-peer') || '';
        var kind = chat.getAttribute('data-kind') || '';
        var timer = null, row = null, sx = 0, sy = 0;

        function markRevoked(id, mine) {
            var el = chat.querySelector('[data-id="' + id + '"]');
            if (!el || (el.classList && el.classList.contains('wx-rev'))) return;
            var d = document.createElement('div');
            d.className = 'wx-bubble-tm wx-rev';
            d.setAttribute('data-id', id);
            d.textContent = (mine ? '你' : '对方') + '撤回了一条消息';
            if (el.parentNode) el.parentNode.replaceChild(d, el);
        }
        window.wxMarkRevoked = markRevoked;

        function ask(id) {
            var m = document.createElement('div');
            m.className = 'wx-mask';
            m.innerHTML = '<div class="wx-sheet wx-menu">'
                + '<div class="wx-menu-i" data-act="rev">撤回这条消息</div>'
                + '<div class="wx-menu-i wx-menu-c" data-close>取消</div></div>';
            document.body.appendChild(m);
            m.addEventListener('click', function (e) {
                if (e.target === m || (e.target.closest && e.target.closest('[data-close]'))) {
                    m.remove();
                    return;
                }
                if (!(e.target.closest && e.target.closest('[data-act="rev"]'))) return;
                m.remove();
                doRevoke(id);
            });
        }

        function doRevoke(id) {
            var url = (kind === 'group')
                ? ('./group.php?g=' + encodeURIComponent(peer))
                : ('./msg.php?u=' + encodeURIComponent(peer));
            fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                body: 'act=revoke&id=' + encodeURIComponent(id)
            }).then(function (r) {
                return r.json();
            }).then(function (d) {
                if (d && d.ok) {
                    markRevoked(id, true);
                    toast('已撤回');
                } else {
                    toast((d && d.msg) || '撤不了这条');
                }
            }).catch(function () {
                toast('网络没通，再试一次');
            });
        }

        function clearT() {
            if (timer) {
                clearTimeout(timer);
                timer = null;
            }
            row = null;
        }

        chat.addEventListener('touchstart', function (e) {
            var r = e.target.closest && e.target.closest('.wx-bubble-row.mine[data-mine]');
            if (!r || !e.touches || !e.touches.length) return;
            var t = e.touches[0];
            sx = t.clientX;
            sy = t.clientY;
            row = r;
            if (timer) clearTimeout(timer);
            timer = setTimeout(function () {
                timer = null;
                var keep = row;
                row = null;
                if (!keep) return;
                ask(keep.getAttribute('data-id'));
            }, 450);
        }, { passive: true });

        chat.addEventListener('touchmove', function (e) {
            if (!timer || !e.touches || !e.touches.length) return;
            var t = e.touches[0];
            if (Math.abs(t.clientX - sx) > 14 || Math.abs(t.clientY - sy) > 14) clearT();
        }, { passive: true });

        chat.addEventListener('touchend', clearT);
        chat.addEventListener('touchcancel', clearT);

        /* 网页上点一下气泡旁边那个「撤回」小字，直接撤（跟长按 / 右键并存） */
        chat.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('.wx-rev-txt');
            if (!b) return;
            e.preventDefault();
            e.stopPropagation();
            if (b.disabled) return;
            b.disabled = true;
            doRevoke(b.getAttribute('data-id'));
            setTimeout(function () {
                if (b && b.parentNode) b.disabled = false;
            }, 1600);
        }, true);

        /* 电脑上用右键，手机上是长按 */
        chat.addEventListener('contextmenu', function (e) {
            var r = e.target.closest && e.target.closest('.wx-bubble-row.mine[data-mine]');
            if (!r) return;
            e.preventDefault();
            ask(r.getAttribute('data-id'));
        });
    })();
    /* ---------- 底部「消息」未读红点：进页面先算一次，之后每 10 秒刷 ---------- */
    (function badgeRefresh() {
        var nav = document.querySelector('.wx-tabbar');
        if (!nav) return;
        var link = nav.querySelector('a[href*="msg.php"]');
        if (!link) return;
        var holder = link.querySelector('.wx-tab-i') || link;

        function set(n) {
            var el = holder.querySelector('.wx-dot');
            if (!n) {
                if (el && el.parentNode) el.parentNode.removeChild(el);
                return;
            }
            if (!el) {
                el = document.createElement('em');
                el.className = 'wx-dot';
                holder.appendChild(el);
            }
            el.textContent = n > 99 ? '99+' : String(n);
        }

        function pull() {
            fetch('./msg.php?ajax=badge', { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d && d.ok) set(d.n); })
                .catch(function () { });
        }

        setInterval(pull, 10000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) pull();
        });
        pull();
    })();
    /* ---------- 复制群号：群设置页群号后面那个「复制」小字 ---------- */
    (function copyGid() {
        document.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('.wx-copy');
            if (!b) return;
            e.preventDefault();
            var t = (b.getAttribute('data-copy') || '').trim();
            if (!t) return;

            function done() {
                toast('群号已复制');
                var old = b.getAttribute('data-txt');
                if (!old) {
                    old = b.textContent;
                    b.setAttribute('data-txt', old);
                }
                b.textContent = '已复制';
                setTimeout(function () { b.textContent = old; }, 1500);
            }

            function fallback() {
                try {
                    var ta = document.createElement('textarea');
                    ta.value = t;
                    ta.style.position = 'fixed';
                    ta.style.top = '-1000px';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    ta.setSelectionRange(0, ta.value.length);
                    var r = document.execCommand && document.execCommand('copy');
                    document.body.removeChild(ta);
                    if (r) {
                        done();
                    } else {
                        toast('复制不了，长按群号自己选');
                    }
                } catch (err) {
                    toast('复制不了，长按群号自己选');
                }
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(t).then(done, fallback);
            } else {
                fallback();
            }
        });
    })();
})();
