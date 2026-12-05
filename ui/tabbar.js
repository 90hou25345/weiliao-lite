/* 老页面统一注入底部四栏导航：消息 / 通讯录 / 发现 / 我的
 * 不改动原页面结构，只在 body 末尾追加一个固定定位的导航条。
 */
(function () {
    'use strict';

    var GREEN = '#16B364';
    var GRAY = '#7A7E83';

    function icon(name, on) {
        var c = on ? GREEN : GRAY;
        var f = on ? GREEN : 'none';
        if (name === 'msg') {
            return '<svg viewBox="0 0 24 24"><path d="M4 5.2h16a1 1 0 0 1 1 1v8.6a1 1 0 0 1-1 1H9.4L5.4 19v-3.2H4a1 1 0 0 1-1-1V6.2a1 1 0 0 1 1-1z" fill="' + f + '" stroke="' + c + '" stroke-width="1.6"/></svg>';
        }
        if (name === 'contacts') {
            return '<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.2" fill="' + f + '" stroke="' + c + '" stroke-width="1.6"/><path d="M3 20c0-3.3 2.7-5.6 6-5.6s6 2.3 6 5.6" fill="none" stroke="' + c + '" stroke-width="1.6"/><path d="M17 6.5a3 3 0 0 1 0 6M18 14.6c2.2.5 4 2.6 4 5.4" fill="none" stroke="' + c + '" stroke-width="1.6"/></svg>';
        }
        if (name === 'feed') {
            return '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="' + f + '" stroke="' + c + '" stroke-width="1.6"/><path d="M12 3.6v16.8M3.6 12h16.8" stroke="' + c + '" stroke-width="1.2" opacity=".75"/></svg>';
        }
        return '<svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4" fill="' + f + '" stroke="' + c + '" stroke-width="1.6"/><path d="M4 21c0-4.2 3.6-7 8-7s8 2.8 8 7" fill="none" stroke="' + c + '" stroke-width="1.6"/></svg>';
    }

    var page = (location.pathname.split('/').pop() || 'index.php').toLowerCase();
    var active = 'feed';
    if (page === 'msg.php') {
        active = 'msg';
    } else if (page === 'contacts.php' || page === 'add.php') {
        active = 'contacts';
    } else if (page === 'me.php' || page === 'login.php' || page === 'home.php' || page === 'setup.php') {
        active = 'me';
    }

    var tabs = [
        ['msg', '消息', 'msg.php'],
        ['contacts', '通讯录', 'contacts.php'],
        ['feed', '发现', 'index.php'],
        ['me', '我的', 'me.php']
    ];

    function build() {
        if (document.getElementById('wxNav')) return;

        if (!document.getElementById('wxCss')) {
            var lk = document.createElement('link');
            lk.id = 'wxCss';
            lk.rel = 'stylesheet';
            lk.href = './ui/tabbar.css?v=17';
            document.head.appendChild(lk);
        }

        var nav = document.createElement('nav');
        nav.id = 'wxNav';
        var html = '';
        for (var i = 0; i < tabs.length; i++) {
            var t = tabs[i];
            var on = t[0] === active;
            html += '<a href="./' + t[2] + '" class="' + (on ? 'on' : '') + '">' + icon(t[0], on) + '<span>' + t[1] + '</span></a>';
        }
        nav.innerHTML = html;
        document.body.appendChild(nav);

        // 发现页加一个明显的「发表」按钮，直接跳原站的发布页
        if (active === 'feed' && (page === 'index.php' || page === '')) {
            // 顺手标一个 body class，用来隐藏原站右上角那三个重复图标
            document.body.classList.add('wx-feed-page');
            if (!document.getElementById('wxFab')) {
                var a = document.createElement('a');
                a.id = 'wxFab';
                a.href = './edit.php';
                a.innerHTML = '<span class="i">✎</span><span>发表</span>';
                document.body.appendChild(a);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', build);
    } else {
        build();
    }
    /* 底部「消息」红点：老页面没有 app.js，这里单独刷一次，10 秒一次 */
    function pullBadge() {
        var nav = document.getElementById('wxNav');
        if (!nav) return;
        var link = nav.querySelector('a[href*="msg.php"]');
        if (!link) return;

        function paint(n) {
            var el = link.querySelector('.dot');
            if (!n) {
                if (el && el.parentNode) el.parentNode.removeChild(el);
                return;
            }
            if (!el) {
                el = document.createElement('em');
                el.className = 'dot';
                link.appendChild(el);
            }
            el.textContent = n > 99 ? '99+' : String(n);
        }

        function go() {
            fetch('./msg.php?ajax=badge', { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d && d.ok) paint(d.n); })
                .catch(function () { });
        }

        go();
        setInterval(go, 10000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) go();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pullBadge);
    } else {
        pullBadge();
    }
})();

/* 发现页（原站动态流 index.php）：把作者昵称换成自己设的备注名
 * 原站页面不重写，只在前端替换显示；头像点击跳朋友圈的逻辑不动 */
(function () {
    var map = null;
    var loading = false;

    function paint() {
        if (!map) return;
        var cards = document.querySelectorAll('.sh-content');
        for (var i = 0; i < cards.length; i++) {
            var card = cards[i];
            var av = card.querySelector('img[onclick*="archives.php?user="]');
            if (!av) continue;
            var oc = av.getAttribute('onclick') || '';
            var m = /archives\.php\?user=([0-9a-f]{32})/.exec(oc);
            if (!m) continue;
            var rm = map[m[1]];
            if (!rm) continue;
            var p = card.querySelector('.sh-content-right-head-title p');
            if (p && p.textContent !== rm) p.textContent = rm;
        }
    }

    function load() {
        if (loading) return;
        loading = true;
        fetch('./msg.php?ajax=remarks', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                loading = false;
                if (!d || !d.ok) return;
                map = d.map || {};
                paint();
            })
            .catch(function () { loading = false; });
    }

    function start() {
        if (!document.querySelector('.sh-content')) return;
        load();
        var timer = null;
        /* 动态是往下滑才加载的，新卡片进来后再刷一遍 */
        var mo = new MutationObserver(function () {
            if (timer) return;
            timer = setTimeout(function () { timer = null; paint(); }, 300);
        });
        mo.observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();