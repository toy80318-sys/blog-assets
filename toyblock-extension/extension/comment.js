// 토이블록 네이버 블로그 도우미 — 이웃 소통 · 댓글 도우미
// · 글 화면: 목록·💬 버튼으로 연 글이면 댓글창으로 이동하고, 그 글에 맞춘 댓글 초안을 입력칸에 채워 둡니다.
// · 네이버 검색 · 이웃새글 화면: 블로그 글 옆에 💬 댓글 버튼을 붙입니다.
// 댓글은 사용자가 네이버 [등록]이나 카드의 [✓ 등록 + 서로이웃 신청]을 눌렀을 때만 올라갑니다(누르기 전까지 고칠 수 있음).
(() => {
  const NBX = globalThis.NBX;
  if (!NBX) return;
  const W = NBX.world; // 이 버전의 실행 공간 — 새 버전이 들어오면 W.dead가 되고 버튼·카드를 거둡니다
  if (window.__nbxCmt && window.__nbxCmt === W) return;
  window.__nbxCmt = W || true;
  const own = (el) => (W ? W.own(el) : el);
  const seen = new WeakSet(); // 이미 살펴본 링크(버전마다 따로)
  const IS_MAC = /Mac/i.test(navigator.platform);
  const PASTE = IS_MAC ? '⌘V' : 'Ctrl+V';
  const CSS = `
:host{all:initial}
*{box-sizing:border-box}
.card{position:fixed;right:18px;bottom:18px;z-index:2147483000;width:340px;max-height:72vh;overflow:auto;background:#fff;border:1px solid #cfe9da;border-radius:14px;box-shadow:0 12px 32px rgba(20,30,50,.22);font:13px/1.5 -apple-system,"Malgun Gothic","Apple SD Gothic Neo",sans-serif;color:#1f2328;padding:10px 12px 10px}
.card.busy .list{opacity:.45}
.hd{display:flex;justify-content:space-between;align-items:center;margin-bottom:6px}
.card.min{max-height:none!important;width:auto!important;padding:8px 12px;cursor:pointer}
.card.min .hd{margin:0}
.card.min .st,.card.min .note,.card.min .list,.card.min .tools,.card.min .ft,.card.min [data-a="min"]{display:none!important}
.hd b{font-size:13.5px;color:#027a38}
.x{border:0;background:none;color:#9aa3ae;font-size:14px;cursor:pointer;padding:2px 4px}
.st{font-size:12.5px;background:#f4f6f8;border-radius:9px;padding:7px 9px;margin-bottom:6px;color:#3d4550}
.st.ok{background:#e9f8ef;color:#027a38;font-weight:700}
.st.err{background:#fdecec;color:#b42318}
.note{font-size:11.5px;color:#8a5300;background:#fff7e6;border-radius:8px;padding:6px 8px;margin-bottom:6px}
.it{border:1px solid #e8ebef;border-radius:10px;padding:7px 9px;margin-bottom:6px}
.it.on{border-color:#03a94d;background:#f6fcf8}
.meta{display:flex;gap:6px;align-items:center;font-size:11px;color:#8a94a3}
.no{display:inline-grid;place-items:center;width:17px;height:17px;border-radius:50%;background:#03a94d;color:#fff;font-weight:800;font-size:10.5px}
.badge{margin-left:auto;color:#027a38;font-weight:800}
.tx{margin:4px 0 6px;font-size:13px;line-height:1.55;white-space:pre-wrap;word-break:keep-all;overflow-wrap:anywhere}
.ac{display:flex;gap:6px}
.ac button,.tools button{flex:1;border:1px solid #03a94d;background:#fff;color:#027a38;border-radius:8px;padding:5px 0;font:inherit;font-size:12px;font-weight:700;cursor:pointer}
.ac button:first-child{background:#03a94d;color:#fff}
.tools{display:flex;gap:6px;margin:2px 0 6px}
.tools button:disabled{opacity:.5;cursor:default}
.ft{display:flex;justify-content:space-between;align-items:center;font-size:11px;color:#8a94a3;gap:6px}
.lk{border:0;background:none;color:#8a94a3;font:inherit;font-size:11px;text-decoration:underline;cursor:pointer;padding:0 0 0 6px}
.toast{position:fixed;left:50%;top:18px;transform:translate(-50%,-30px);opacity:0;transition:.25s;z-index:2147483001;background:#1f2328;color:#fff;border-radius:10px;padding:9px 14px;font:700 13px/1.4 -apple-system,"Malgun Gothic",sans-serif;box-shadow:0 8px 20px rgba(0,0,0,.25);pointer-events:none;white-space:nowrap}
.toast.on{opacity:1;transform:translate(-50%,0)}
.qb{display:none;border:1.5px solid #03a94d;background:#f2fbf6;border-radius:10px;padding:7px 9px;margin-bottom:6px;font-size:12px;color:#1f3d2b}
.qb.on{display:block}.qb b{color:#027a38}.qb .qn{font-size:11.5px;color:#5b6470;margin-top:2px}
.qb .qa{display:flex;gap:6px;margin-top:6px}.qb .qa button{flex:1;border:1px solid #03a94d;background:#fff;color:#027a38;border-radius:8px;padding:4px 0;font:inherit;font-size:11.5px;font-weight:700;cursor:pointer}
.qb .qa button.p{background:#03a94d;color:#fff}.qb .qa button[hidden]{display:none}
.card.min .qb{display:none!important}
.rest{display:none;border:1.5px solid #cfe9da;background:#fff;border-radius:10px;padding:8px 10px;margin-bottom:6px}
.rest.on{display:block}.card.min .rest{display:none!important}
.rest .rt{display:flex;align-items:baseline;justify-content:space-between;gap:6px;font-size:12px;color:#5b6470}
.rest .cd{font-size:20px;font-weight:800;color:#027a38;font-variant-numeric:tabular-nums}
.rest .bar{height:5px;background:#e8f5ee;border-radius:9px;overflow:hidden;margin:5px 0 8px}.rest .bar i{display:block;height:100%;width:0;background:#03a94d;transition:width .9s linear}
.rest .tip{background:#f7f9fa;border-radius:9px;padding:8px 10px;min-height:74px}
.rest .tc{font-size:11.5px;font-weight:800;color:#027a38;margin-bottom:3px}
.rest .tt{font-size:12.5px;line-height:1.6;color:#2b323b;transition:opacity .3s}.rest .tt.fade{opacity:0}
.rest .tn{display:flex;align-items:center;justify-content:flex-end;gap:6px;margin-top:5px;font-size:11px;color:#8a94a3}
.rest .tn button{border:1px solid #d5dbe1;background:#fff;color:#5b6470;border-radius:7px;padding:1px 8px;font:inherit;font-size:11px;cursor:pointer}
.go{display:none;gap:6px;margin:0 0 7px}.go.on{display:flex}
.go button{border:1px solid #03a94d;background:#fff;color:#027a38;border-radius:9px;padding:7px 8px;font:inherit;font-size:12.5px;font-weight:800;cursor:pointer}
.go button.p{flex:1;background:#03a94d;color:#fff}.go button[hidden]{display:none}.go button:disabled{opacity:.55;cursor:default}
.go button.done{background:#e9f8ef;color:#027a38;border-color:#bfe8cf}.go button.done:disabled{opacity:1}
.card.min .go{display:none!important}
`;

  const host = location.hostname;
  let settings = NBX.merge(null);
  let remote = {};
  const ready = Promise.all([
    chrome.storage.sync.get('nbx').then((r) => { settings = NBX.merge(r.nbx); }).catch(() => {}),
    chrome.storage.local.get('nbxRemote').then((r) => { remote = NBX.remoteSelectors(r.nbxRemote); }).catch(() => {})
  ]);
  chrome.storage.onChanged.addListener((c, area) => { if (area === 'sync' && c.nbx) settings = NBX.merge(c.nbx.newValue); });
  const send = (m) => chrome.runtime.sendMessage(m).catch(() => null);
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const clean = (s) => String(s == null ? '' : s).replace(/[​-‍﻿]/g, '').replace(/\s+/g, ' ').trim();
  async function waitFor(fn, ms, step = 200) {
    const end = Date.now() + ms;
    for (;;) {
      let v = null;
      try { v = fn(); } catch (_) {}
      if (v) return v;
      if (Date.now() > end) return null;
      await sleep(step);
    }
  }
  // 확장 쪽 복사가 안 될 때 이 페이지에서 직접 복사합니다
  async function copyLocal(text) {
    try { await navigator.clipboard.writeText(text); return true; } catch (_) {}
    // 임시 입력칸을 쓰는 동안 빼앗긴 포커스·커서를 원래 자리(댓글 입력칸)로 돌려놓습니다
    const prev = document.activeElement;
    const sel = getSelection();
    const range = sel && sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null;
    try {
      const ta = document.createElement('textarea');
      ta.value = text; ta.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0';
      (document.body || document.documentElement).appendChild(ta);
      ta.select();
      const ok = document.execCommand('copy');
      ta.remove();
      return ok;
    } catch (_) { return false; }
    finally {
      try { if (prev && prev.focus) prev.focus({ preventScroll: true }); if (range) { sel.removeAllRanges(); sel.addRange(range); } } catch (_) {}
    }
  }

  if (host === 'search.naver.com' || host === 'section.blog.naver.com') {
    if (window.top === window || host === 'section.blog.naver.com') ready.then(() => { if (settings.cmt.linkButtons) linkMode(); });
    return;
  }
  if (!/(^|\.)blog\.naver\.com$/.test(host)) return;
  if (/Redirect=Write|\/postwrite|PostWriteForm|PostUpdateForm|Redirect=Update/i.test(location.href)) return;
  pressMode();
  postMode();

  // ───────────── 블로그의 [이웃추가] 버튼 누르기 ─────────────
  // 댓글 카드의 [등록 + 서로이웃 신청]을 사용자가 누르면, 이 탭의 모든 프레임이 블로그 자체의 [이웃추가] 버튼을 찾아 봅니다.
  // 찾은 프레임이 그 버튼을 눌러 네이버가 이웃 추가 창(또는 화면 안 상자)을 열게 합니다.
  function pressMode() {
    const vis = (el) => !!(el && el.isConnected && el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden' && getComputedStyle(el).display !== 'none');
    const OURS = '#nbx-cmt-host, #nbx-panel-host, #nbx-buddy-hint, #nbx-bar';
    const labelOf = (el) => clean(el.innerText || el.textContent || el.getAttribute('aria-label') || el.getAttribute('title') || (el.querySelector && el.querySelector('img[alt]') ? el.querySelector('img[alt]').getAttribute('alt') : ''));
    const attrsOf = (el) => [el.className && el.className.baseVal != null ? el.className.baseVal : el.className, el.id, el.getAttribute('onclick'), el.getAttribute('href'), el.getAttribute('data-click-area'), el.getAttribute('data-blog-id'), el.getAttribute('data-blogid')].join(' ').toLowerCase();
    function findBuddyButton(blogId) {
      const id = String(blogId || '').toLowerCase();
      let best = null, bestScore = 0, already = null;
      const els = [...document.querySelectorAll('a, button, [role="button"]')];
      document.querySelectorAll('img[alt*="이웃"]').forEach((img) => { const a = img.closest('a, button, [role="button"]'); if (a) els.push(a); });
      for (const el of els) {
        if (!vis(el) || el.closest(OURS)) continue;
        const t = labelOf(el);
        if (!t || t.length > 14) continue;
        const at = attrsOf(el);
        if (/^[+＋]?\s*이웃\s?추가(하기)?$/.test(t)) {
          let sc = 1;
          if (/buddy|neighbor/.test(at)) sc += 2;
          if (id && at.includes(id)) sc += 2;
          if (sc > bestScore) { best = el; bestScore = sc; }
        } else if (/^(서로\s?이웃|이웃)(\s?(중|맺기\s?중|신청\s?중))?$/.test(t) && /buddy|neighbor/.test(at)) already = el;
      }
      return { btn: best, already };
    }
    chrome.runtime.onMessage.addListener((m, sender, reply) => {
      if (sender.id !== chrome.runtime.id || !m || m.type !== 'nbx-nb-press') return false;
      const { btn, already } = findBuddyButton(m.blogId);
      if (!btn) { if (already) { reply({ already: true }); } return false; } // 버튼이 없는 프레임은 대답하지 않음(다른 프레임이 대답)
      const BOX = '[role="dialog"], .layer, .ly, [class*="layer"], [class*="popup"], [class*="modal"], form';
      const before = new Set([...document.querySelectorAll(BOX)].filter(vis)); // 누르기 전부터 보이던 상자는 빼고 봅니다
      btn.click();
      reply({ clicked: true, top: window.top === window });
      // 새 창 대신 화면 안 상자로 뜨는 경우: 서로이웃 고르는 칸이 있는 상자를 찾아 같은 방식으로 돕습니다
      const t0 = Date.now();
      const watch = () => {
        const box = [...document.querySelectorAll(BOX)]
          .filter((el) => !before.has(el))
          .find((el) => vis(el) && !el.closest(OURS) && /서로\s?이웃/.test(el.innerText || '') && (el.querySelector('input[type="radio"], textarea')));
        if (box && globalThis.__nbxBuddyStart) { globalThis.__nbxBuddyStart(box, m.blogId); return; }
        if (Date.now() - t0 < 6000) setTimeout(watch, 300);
      };
      setTimeout(watch, 300);
      return false;
    });
  }

  // ───────────── 검색 · 이웃새글 화면: 💬 버튼 ─────────────
  function linkMode() {
    const POST = /^https?:\/\/(?:m\.)?blog\.naver\.com\/([A-Za-z0-9_-]{2,40})\/(\d{6,20})(?:[/?#]|$)/;
    const PV = /^https?:\/\/(?:m\.)?blog\.naver\.com\/PostView\.n(?:aver|hn)\?([^#]+)/;
    const HOME = /^https?:\/\/(?:m\.)?blog\.naver\.com\/([A-Za-z0-9_-]{2,40})\/?(?:[?#]|$)/;
    const parse = (href) => {
      const h = String(href || '');
      let m = h.match(POST);
      if (m) return { blogId: m[1], logNo: m[2] };
      m = h.match(PV);
      if (m) {
        const q = new URLSearchParams(m[1]);
        const b = q.get('blogId'), l = q.get('logNo');
        if (/^[A-Za-z0-9_-]{2,40}$/.test(b || '') && /^\d{6,20}$/.test(l || '')) return { blogId: b, logNo: l };
      }
      return null;
    };
    const st = document.createElement('style');
    st.textContent = `.nbx-cbtn{all:initial;display:inline-block!important;margin:0 0 0 6px!important;padding:0 8px!important;height:20px!important;line-height:18px!important;border:1px solid #03a94d!important;border-radius:10px!important;background:#fff!important;color:#027a38!important;font:600 11.5px/18px -apple-system,"Malgun Gothic","Apple SD Gothic Neo",sans-serif!important;cursor:pointer!important;vertical-align:middle!important;white-space:nowrap!important;box-sizing:border-box!important;position:relative;z-index:2}
.nbx-cbtn:hover{background:#e9f8ef!important}.nbx-cbtn.done{border-color:#b8c0ca!important;color:#6b7280!important}`;
    (document.head || document.documentElement).appendChild(st);
    const done = new Map();
    const retry = new Map();
    const relation = host === 'section.blog.naver.com' ? 'buddy' : 'other';
    function nickNear(a, blogId) {
      let el = a;
      for (let i = 0; i < 6 && el; i++) {
        el = el.parentElement;
        if (!el) break;
        for (const c of el.querySelectorAll('a[href]')) {
          const m = String(c.href).match(HOME);
          if (m && m[1].toLowerCase() === blogId.toLowerCase()) {
            const t = clean(c.textContent);
            if (t && t.length <= 30) return t;
          }
        }
        if (el.matches('li, article')) break;
      }
      return '';
    }
    function mark(keys) {
      if (!keys.length) return;
      send({ type: 'nbx-cmt-log', keys }).then((r) => {
        if (!r || !r.marks) return;
        Object.entries(r.marks).forEach(([k, v]) => {
          const b = done.get(k);
          if (b && v.p) { b.classList.add('done'); b.textContent = '✓ 댓글'; }
        });
      });
    }
    function scan() {
      const fresh = [];
      for (const a of document.querySelectorAll('a[href*="blog.naver.com"]')) {
        if (seen.has(a) || a.closest('.nbx-cbtn')) continue;
        const p = parse(a.href);
        if (!p) { seen.add(a); continue; }
        const text = clean(a.innerText || a.textContent);
        if (text.length < 4) continue; // 썸네일·짧은 링크(글자가 나중에 채워질 수 있어 표시만 미룹니다)
        seen.add(a);
        const key = p.blogId.toLowerCase() + '/' + p.logNo;
        const old = done.get(key);
        if (old && old.isConnected) continue;
        // 화면이 다시 그려져 버튼이 사라졌으면 다시 붙입니다(화면과 다투지 않게 글마다 5번까지)
        const n = retry.get(key) || 0;
        if (n >= 5) continue;
        retry.set(key, n + 1);
        if (W && W.dead) return;
        const b = own(document.createElement('button'));
        b.type = 'button';
        b.className = 'nbx-cbtn';
        b.textContent = '💬 댓글';
        b.title = '토이블록: 새 탭에서 이 글의 댓글창으로 이동하고, 그 글에 맞춘 댓글을 복사해 둡니다';
        b.addEventListener('click', (e) => {
          e.preventDefault(); e.stopPropagation();
          b.classList.add('done');
          send({ type: 'nbx-cmt-open', blogId: p.blogId, logNo: p.logNo, title: text.slice(0, 150), nick: nickNear(a, p.blogId), relation }).then((r) => {
            if (r && r.error === 'deleted') { b.classList.remove('done'); b.textContent = '삭제된 글'; b.disabled = true; b.title = '삭제되었거나 볼 수 없는 글이라 열지 않았어요'; }
          });
        }, true);
        ['mousedown', 'mouseup', 'pointerdown', 'pointerup'].forEach((ev) => b.addEventListener(ev, (e) => e.stopPropagation(), true));
        // 제목이 말줄임(줄 수 제한) 상자 안에 있으면 상자 바로 뒤에 붙여 가려지지 않게 합니다
        let at = a;
        try {
          const ps = a.parentElement && getComputedStyle(a.parentElement);
          if (ps && (ps.overflow === 'hidden' || (ps.webkitLineClamp && ps.webkitLineClamp !== 'none')) && !a.parentElement.matches('li, article, body')) at = a.parentElement;
        } catch (_) {}
        at.insertAdjacentElement('afterend', b);
        done.set(key, b);
        fresh.push(key);
      }
      mark(fresh);
    }
    let t = null;
    const later = () => { clearTimeout(t); t = setTimeout(scan, 300); };
    scan();
    new MutationObserver(later).observe(document.documentElement, { childList: true, subtree: true });
  }

  // ───────────── 글 화면: 댓글창 이동 · 초안 ─────────────
  function postMode() {
    const SEL = {
      button: ['a.btn_comment', 'a[id^="Comi"]', '.btn_comment', '.area_comment a._cmtList', 'button.btn_comment'],
      area: ['[id^="naverComment"]', '.u_cbox'],
      input: ['#naverComment__write_textarea', '[id$="__write_textarea"]', 'textarea.u_cbox_text', '.u_cbox_text[contenteditable="true"]', '.u_cbox_text', '.u_cbox_inbox textarea', '.u_cbox_write textarea', '.u_cbox [contenteditable="true"]'],
      guide: ['.u_cbox_guide'],
      submit: ['.u_cbox_btn_upload', 'button[data-action*="write#request"]']
    };
    const REMOTE = { button: 'cmtButton', input: 'cmtInput', guide: 'cmtGuide', submit: 'cmtSubmit' };
    const selList = (name) => { const r = REMOTE[name] && remote[REMOTE[name]]; return (r && r.sel ? [r.sel] : []).concat(SEL[name]); };
    const qa = (s, root = document) => { try { return [...root.querySelectorAll(s)]; } catch (_) { return []; } };
    const shown = (el) => !!(el && el.isConnected && (el.offsetWidth || el.offsetHeight || el.getClientRects().length) && getComputedStyle(el).visibility !== 'hidden');
    const first = (name, root = document) => { for (const s of selList(name)) { const el = qa(s, root).find((x) => !x.closest('#nbx-cmt-host')); if (el) return el; } return null; };
    const isSubmit = (el) => selList('submit').some((s) => { try { return !!el.closest(s); } catch (_) { return false; } });
    const inReply = (el) => !!el.closest('.u_cbox_reply_area, .u_cbox_reply, [class*="reply_area"]');
    const commentArea = () => { for (const s of SEL.area) { const el = qa(s).find(shown); if (el) return el; } return null; };
    // 댓글 입력칸: 답글 칸이 아닌, 화면에 보이는 칸만 "열린 것"으로 봅니다
    function findInput(visibleOnly = true) {
      for (const s of selList('input')) {
        const list = qa(s).filter((el) => !el.closest('#nbx-cmt-host') && !inReply(el));
        const vis = list.find(shown);
        if (vis) return vis;
        if (!visibleOnly && list[0]) return list[0];
      }
      return null;
    }
    const safeToggle = (el) => el && !isSubmit(el) && !el.closest('#nbx-cmt-host') && (/댓글/.test(el.textContent || '') || /^Comi/.test(el.id || ''));
    function findButton(logNo) {
      if (logNo) { const byId = document.getElementById('Comi' + logNo); if (safeToggle(byId)) return byId; }
      for (const s of selList('button')) { const el = qa(s).find(safeToggle); if (el) return el; }
      // 마지막 방법: 댓글 영역 안에서 "댓글 N"이라고 적힌 버튼만
      return qa('[class*="comment" i] a, [class*="comment" i] button, [id*="comment" i] a, [id*="comment" i] button')
        .find((el) => /^\s*댓글\s*\d*\s*$/.test(el.textContent || '') && safeToggle(el) && !el.closest('.u_cbox')) || null;
    }
    const postContainer = () => document.querySelector('.se-main-container, #postViewArea, .post-view, [id^="post-view"]');
    const topDoc = (() => { try { return window.top !== window && window.top.document ? window.top.document : null; } catch (_) { return null; } })();
    const meta = (prop) => {
      for (const d of [document, topDoc]) {
        if (!d) continue;
        const m = d.querySelector(`meta[property="${prop}"]`);
        if (m && clean(m.getAttribute('content'))) return clean(m.getAttribute('content'));
      }
      return '';
    };
    // 선택자를 하나씩 우선순위대로(쉼표로 묶으면 문서 순서로 첫 요소가 잡힙니다)
    const firstText = (sels) => { for (const s of sels) { const el = qa(s)[0]; const t = el && clean(el.innerText); if (t) return t; } return ''; };
    function ids() {
      let blogId = null, logNo = null;
      try {
        const u = new URL(location.href);
        blogId = u.searchParams.get('blogId');
        logNo = u.searchParams.get('logNo');
        if (!logNo) { const m = u.pathname.match(/^\/([A-Za-z0-9_-]{2,40})\/(\d{6,20})/); if (m) { blogId = blogId || m[1]; logNo = m[2]; } }
      } catch (_) {}
      if (!logNo) { const pv = document.querySelector('[id^="post-view"]'); if (pv) { const n = pv.id.replace(/\D/g, ''); if (n.length >= 6) logNo = n; } }
      if (!blogId) { const inp = document.querySelector('input#blogId, input[name="blogId"]'); if (inp && inp.value) blogId = inp.value; }
      return { blogId: blogId && /^[A-Za-z0-9_-]{2,40}$/.test(blogId) ? blogId : null, logNo: logNo && /^\d{6,20}$/.test(logNo) ? logNo : null };
    }
    function readPost(job) {
      const c = postContainer();
      const title = firstText(['.se-title-text', '.se-documentTitle .se-text-paragraph']) || meta('og:title') || firstText(['.htitle', '.pcol1', '.se_title', '.tit_h3']) || (job && job.title) || '';
      const nick = (meta('naverblog:nickname') || firstText(['#nickNameArea', '.blog_author .nick', '.writer .nick', '.author .nick']) || (job && job.nick) || firstText(['.nick'])).replace(/\s*\([^)]*\)$/, '');
      const blogName = meta('naverblog:title') || firstText(['#blogTitleName', '.blog_name', '.se_blogname']);
      const sections = c ? qa('.se-sectionTitle .se-text-paragraph, .se-section-sectionTitle .se-text-paragraph', c).map((el) => clean(el.innerText)).filter(Boolean).slice(0, 8) : [];
      const paras = c ? qa('.se-text-paragraph', c).filter((p) => !p.closest('.se-documentTitle, .se-sectionTitle, .se-section-sectionTitle')).map((p) => clean(p.innerText)).filter(Boolean) : [];
      let body = paras.join('\n');
      if (!body && c) body = clean(c.innerText);
      const images = c ? qa('img.se-image-resource, .se-image img, .se_mediaImage, #postViewArea img', c).length : undefined;
      return { ...ids(), title: title.slice(0, 150), nick: nick.slice(0, 30), blogName: blogName.slice(0, 60), sections, body: body.slice(0, 5000), images };
    }

    // 댓글창 열기: 이미 열려 있으면 버튼을 누르지 않고(누르면 닫힘), 로그인 안내가 보이면 멈춥니다
    async function openCommentBox(logNo) {
      let input = findInput();
      if (!input) {
        if (!commentArea()) {
          const btn = findButton(logNo);
          if (btn) { try { btn.scrollIntoView({ block: 'center' }); } catch (_) {} btn.click(); }
          await waitFor(() => commentArea() || findInput(), 7000);
        }
        const area = commentArea();
        const guide = area ? first('guide', area) : null;
        if (area && (/로그인/.test(area.innerText || '') && !findInput())) return { login: true };
        if (guide && shown(guide) && !/로그인/.test(guide.textContent || '')) { guide.click(); await sleep(150); }
        input = await waitFor(() => findInput(), 3000);
      }
      if (!input) {
        const area = commentArea() || document.querySelector('.area_comment');
        if (area) { try { area.scrollIntoView({ block: 'center' }); } catch (_) {} }
        return null;
      }
      const wrap = input.closest('.u_cbox_write_wrap, .u_cbox_write_box, .u_cbox_write, [id^="naverComment"], .u_cbox') || input.parentElement;
      // 입력칸과 등록 버튼이 화면 아래쪽에 오도록 맞춰, 위쪽에 도우미 카드 자리를 남깁니다
      const target = wrap && wrap.getBoundingClientRect().height < innerHeight * 0.6 ? wrap : input;
      try { target.scrollIntoView({ block: 'end' }); } catch (_) {}
      try { (document.scrollingElement || document.documentElement).scrollBy(0, 28); } catch (_) {}
      try { input.focus({ preventScroll: true }); } catch (_) {}
      return { input, wrap };
    }
    const inputOf = (box) => (box && box.input && shown(box.input) ? box.input : findInput());
    const valueOf = (el) => (!el ? '' : el.tagName === 'TEXTAREA' || el.tagName === 'INPUT' ? el.value : el.innerText);
    function prefill(el, text) {
      if (!el || !shown(el)) return false;
      try { el.focus({ preventScroll: true }); } catch (_) {}
      if (el.tagName === 'TEXTAREA' || el.tagName === 'INPUT') {
        const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, text);
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true, key: ' ' }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
        return el.value === text;
      }
      const sel = getSelection();
      const r = document.createRange();
      r.selectNodeContents(el);
      sel.removeAllRanges();
      sel.addRange(r);
      try { document.execCommand('insertText', false, text); } catch (_) {}
      if (clean(el.innerText) !== clean(text)) { el.textContent = text; el.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'insertText', data: text })); }
      return clean(el.innerText) === clean(text);
    }
    // 자동으로 채울 때는 입력칸이 비어 있거나 직전에 확장이 채운 글 그대로일 때만(사용자가 고친 글은 지우지 않음)
    function autoFill(text) {
      const el = inputOf(active.box);
      if (!el) return false;
      const cur = clean(valueOf(el));
      if (cur && cur !== clean(active.lastFilled || '')) return false;
      const ok = prefill(el, text);
      if (ok) active.lastFilled = text;
      return ok;
    }

    // ── 화면 카드 ──
    // 글 프레임이 화면보다 길게 늘어나는 스킨이면(위쪽 창이 스크롤) 카드를 맨 위 창에 띄웁니다
    const useTop = (() => { try { return !!topDoc && window.frameElement && innerHeight > window.top.innerHeight + 40; } catch (_) { return false; } })();
    const hostDoc = useTop ? topDoc : document;
    const hostWin = useTop ? window.top : window;
    const toHost = (r) => { if (!useTop) return r; const f = window.frameElement.getBoundingClientRect(); return { top: r.top + f.top, bottom: r.bottom + f.top, left: r.left + f.left, right: r.right + f.left, height: r.height }; };
    let hostEl = null, root = null;
    const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
    function ensureCard() {
      if (hostEl && hostEl.isConnected) return;
      if (W && W.dead) return;
      hostEl = own(hostDoc.createElement('div'));
      if (W) { const h = hostEl; W.onRetire(() => h.remove()); } // 위쪽 문서에 붙인 카드도 거둡니다
      hostEl.id = 'nbx-cmt-host';
      root = hostEl.attachShadow({ mode: 'open' });
      root.innerHTML = `<style>${CSS}</style><div class="card"><div class="hd" data-a="expand"><b>💬 토이블록 댓글 도우미</b><span><button class="x" data-a="min" title="접기">—</button><button class="x" data-a="close" title="닫기">✕</button></span></div><div class="qb"><div class="qt"></div><div class="qn"></div><div class="qa"><button data-a="qresume" class="p" hidden>이어 하기</button><button data-a="qskip">건너뛰기 →</button><button data-a="qstop">멈추기</button></div></div><div class="rest"><div class="rt"><span>다음 글까지</span><b class="cd">0:00</b></div><div class="bar"><i></i></div><div class="tip"><div class="tc"></div><div class="tt"></div><div class="tn"><button data-a="tprev" title="이전 팁">◀</button><span class="ti"></span><button data-a="tnext" title="다음 팁">▶</button></div></div></div><div class="st"></div><div class="go"><button data-a="post" class="p">✓ 댓글 등록</button><button data-a="nb" hidden>＋ 서로이웃</button></div><div class="note"></div><div class="list"></div><div class="tools"><button data-a="regen">↻ 다시 만들기</button><button data-a="tpl">템플릿으로</button></div><div class="ft"><span class="stats"></span><span class="links"><button class="lk" data-a="diag">진단 정보 복사</button><button class="lk" data-a="settings">설정</button></span></div></div><div class="toast"></div>`;
      (hostDoc.body || hostDoc.documentElement).appendChild(hostEl);
      root.addEventListener('click', onCardClick);
      placeCard();
    }
    const $ = (s) => root && root.querySelector(s);
    // 카드가 댓글 입력칸·등록 버튼을 가리지 않게: 옆에 자리가 있으면 옆으로, 없으면 입력칸 위·아래 중 넓은 쪽으로
    function placeCard() {
      if (!hostEl || !hostEl.isConnected) return;
      const card = $('.card');
      const vw = hostDoc.documentElement.clientWidth || hostWin.innerWidth, vh = hostWin.innerHeight;
      const W = Math.min(340, vw - 24);
      card.style.width = W + 'px';
      const wrap = active && active.box && active.box.wrap && active.box.wrap.isConnected ? active.box.wrap : null;
      const r = wrap ? toHost(wrap.getBoundingClientRect()) : null;
      let st = { left: 'auto', right: '18px', top: 'auto', bottom: '18px', maxHeight: (vh - 36) + 'px' };
      if (r && r.bottom > 0 && r.top < vh && !card.classList.contains('min')) {
        if (vw - r.right >= W + 32) st = { left: (r.right + 16) + 'px', right: 'auto', top: '12px', bottom: 'auto', maxHeight: (vh - 24) + 'px' };
        else if (r.left >= W + 32) st = { left: (r.left - W - 16) + 'px', right: 'auto', top: '12px', bottom: 'auto', maxHeight: (vh - 24) + 'px' };
        else {
          const above = r.top - 24, below = vh - r.bottom - 24;
          st = above >= below
            ? { left: 'auto', right: '18px', top: '12px', bottom: 'auto', maxHeight: Math.max(150, above) + 'px' }
            : { left: 'auto', right: '18px', top: 'auto', bottom: '12px', maxHeight: Math.max(150, below) + 'px' };
        }
      }
      Object.assign(card.style, st);
    }
    let placeRaf = 0;
    const placeSoon = () => { if (!placeRaf) placeRaf = requestAnimationFrame(() => { placeRaf = 0; placeCard(); }); };
    addEventListener('scroll', placeSoon, { passive: true, capture: true });
    addEventListener('resize', placeSoon);
    if (useTop) { try { hostWin.addEventListener('scroll', placeSoon, { passive: true, capture: true }); hostWin.addEventListener('resize', placeSoon); } catch (_) {} }
    function setStatus(msg, kind) { ensureCard(); const s = $('.st'); s.textContent = msg; s.className = 'st' + (kind ? ' ' + kind : ''); placeSoon(); }
    function setNote(msg) { ensureCard(); const n = $('.note'); n.textContent = msg || ''; n.style.display = msg ? '' : 'none'; }
    function setBusy(b) { ensureCard(); root.querySelectorAll('.tools button').forEach((x) => (x.disabled = b)); $('.card').classList.toggle('busy', b); }
    function toast(msg) {
      ensureCard();
      const t = $('.toast');
      t.textContent = msg;
      t.classList.add('on');
      clearTimeout(t._h);
      t._h = setTimeout(() => t.classList.remove('on'), 3200);
    }
    function setStats(s) {
      if (!s) return;
      const parts = [`오늘 댓글 ${s.today}개`];
      if (s.last) { const m = Math.floor((Date.now() - s.last) / 60000); parts.push(m < 1 ? '방금 등록' : m < 60 ? `${m}분 전 등록` : `${Math.floor(m / 60)}시간 전 등록`); }
      $('.stats').textContent = parts.join(' · ');
    }
    function pacing(s) {
      if (!s) return '';
      if (s.last && Date.now() - s.last < 60e3) return '직전 댓글을 등록한 지 1분이 안 됐어요. 글을 읽고 천천히 남기면 도배로 보이지 않아요.';
      if (s.hour >= 20) return `최근 1시간에 댓글 ${s.hour}개를 등록했어요. 잠시 쉬었다가 이어 가는 게 좋아요.`;
      return '';
    }
    // 천천히 소통 쉬는 시간: 남은 시간과 진행 막대, 10초마다 바뀌는 주의사항·팁
    const TIPS = globalThis.NBXTIPS;
    const TIP_KEY = 'nbxTipPos', TIP_EVERY = 10e3;
    let restTimer = null, rest = null, tipDeck = null, tipPos = 0, tipAt = 0, nudged = false;
    function showTip(step) {
      if (!TIPS || !root) return;
      if (!tipDeck) return;
      tipPos = (tipPos + step + tipDeck.length) % tipDeck.length;
      const tp = tipDeck[tipPos];
      const tt = root.querySelector('.rest .tt');
      tt.classList.add('fade');
      setTimeout(() => {
        if (!root) return;
        root.querySelector('.rest .tc').textContent = tp.label;
        tt.textContent = tp.text;
        tt.classList.remove('fade');
        root.querySelector('.rest .ti').textContent = `${tipPos + 1} / ${tipDeck.length}`;
      }, step ? 250 : 0);
      tipAt = Date.now();
      chrome.storage.local.set({ [TIP_KEY]: { seed: tipDeck.seed, i: tipPos } }).catch(() => {});
    }
    async function restBox(r) {
      const box = root && root.querySelector('.rest');
      if (!box) return;
      if (!r) { rest = null; clearInterval(restTimer); restTimer = null; box.classList.remove('on'); const hb = root.querySelector('.hd b'); if (hb) hb.textContent = '💬 토이블록 댓글 도우미'; return; }
      const fresh = !rest || rest.until !== r.until;
      rest = r;
      box.classList.add('on');
      if (fresh) {
        nudged = false;
        if (TIPS && !tipDeck) {
          const st = await chrome.storage.local.get(TIP_KEY).then((x) => x && x[TIP_KEY]).catch(() => null);
          const seed = st && st.seed ? st.seed : (Date.now() % 2147483647) || 7;
          tipDeck = TIPS.deck(seed); tipDeck.seed = seed;
          tipPos = st && st.seed ? (st.i || 0) : -1;
        }
        showTip(1);
      }
      if (!restTimer) restTimer = setInterval(tickRest, 1000);
      tickRest();
    }
    function tickRest() {
      if (!rest || !root) return;
      const left = Math.max(0, rest.until - Date.now());
      const sec = Math.ceil(left / 1000);
      const txt = `${Math.floor(sec / 60)}:${String(sec % 60).padStart(2, '0')}`;
      root.querySelector('.rest .cd').textContent = txt;
      root.querySelector('.rest .bar i').style.width = `${Math.min(100, 100 - (left / rest.ms) * 100)}%`;
      const hb = root.querySelector('.hd b');
      if (hb) hb.textContent = $('.card').classList.contains('min') ? `🐢 다음 글까지 ${txt}` : '💬 토이블록 댓글 도우미';
      if (Date.now() - tipAt >= TIP_EVERY) showTip(1);
      // 알람이 늦을 때를 대비해, 시간이 지나도 넘어가지 않으면 한 번 더 알려 줍니다
      if (!left && !nudged && Date.now() - rest.until > 4000) { nudged = true; send({ type: 'nbx-cmt-queue-now' }); }
    }
    // 연속 소통 막대: 몇 번째 글인지, 건너뛰기·멈추기, 멈춘 뒤 이어 하기
    function renderQueue(v) {
      const qb = $('.qb');
      if (!qb || !active || !active.job.queue) return;
      const q = active.job.queue;
      v = v || active.qview || { state: 'run' };
      active.qview = v;
      qb.classList.add('on');
      const btn = (a) => root.querySelector(`.qb [data-a="${a}"]`);
      const running = v.state === 'run';
      const resting = !!(running && v.pace && v.pace.rest);
      btn('qskip').hidden = !running; btn('qstop').hidden = !(running || v.state === 'paused');
      btn('qskip').textContent = resting ? '지금 다음 글로 →' : '건너뛰기 →';
      btn('qskip').disabled = false;
      restBox(resting ? v.pace.rest : null);
      btn('qresume').hidden = v.state !== 'paused';
      const t = qb.querySelector('.qt'), n = qb.querySelector('.qn');
      if (v.state === 'done') { t.innerHTML = v.pace ? '<b>🐢 천천히 소통 끝 ✓</b>' : '<b>연속 소통 끝 ✓</b>'; n.textContent = `등록 ${v.done}개 · 건너뜀 ${v.skipped}개. 수고했어요!${v.note ? ' ' + v.note : ''}`; }
      else if (v.state === 'stopped') { t.innerHTML = '<b>연속 소통을 멈췄어요</b>'; n.textContent = v.note || '목록에서 다시 시작할 수 있어요.'; }
      else if (v.state === 'paused') { t.innerHTML = '<b>잠시 쉬어 가요</b>'; n.textContent = v.note; }
      else if (v.pace) {
        const left = Math.max(0, Math.ceil((v.pace.endAt - Date.now()) / 60e3));
        t.innerHTML = `<b>🐢 천천히 소통 ${Math.min(v.done + (active.posted && !resting ? 1 : 0), v.pace.target)}/${v.pace.target}</b> · 남은 시간 ${left}분`;
        n.textContent = resting ? '등록했어요 ✓ 쉬는 동안 아래 팁을 읽어 보세요. 시간이 되면 다음 글이 열려요.'
          : active.posted ? (active.nb === 'wait' ? '등록했어요 ✓ 서로이웃 신청을 마치면 쉬는 시간이 시작돼요.' : '등록했어요 ✓')
          : left <= 0 ? '1시간이 지났어요. 이 글까지 남기면 천천히 소통을 마쳐요.' : '글을 천천히 읽고 댓글을 확인해 등록해 주세요.';
      }
      else { t.innerHTML = `<b>연속 소통 ${q.n}/${q.total}</b>`; n.textContent = active.posted ? (active.nb === 'wait' ? '등록했어요 ✓ 서로이웃 신청을 마치면 다음 글로 넘어가요.' : '등록했어요 ✓ 곧 다음 글로 넘어가요.') : '댓글을 확인하고 등록하면 다음 글로 넘어가요.'; }
      placeSoon();
    }
    chrome.runtime.onMessage.addListener((m, sender) => {
      if (sender.id === chrome.runtime.id && m && m.type === 'nbx-queue-state' && active && active.job.queue) renderQueue(m.view);
      return false;
    });
    // ── 한 번에: [✓ 등록 + 서로이웃 신청] ──
    // 사용자가 이 버튼을 누르면, 입력칸에 있는 댓글(고친 그대로)을 네이버 [등록]으로 올리고, 이 블로그에 서로이웃 신청 창을 엽니다.
    const nbLabel = () => (settings.cmt.buddyType === 'follow' ? '이웃 추가' : '서로이웃 신청');
    const wantsBuddy = () => !!active && active.job.relation !== 'buddy' && settings.cmt.buddyAuto !== false && !active.nb;
    function renderGo() {
      const go = $('.go');
      if (!go || !active) return;
      const post = go.querySelector('[data-a="post"]'), nb = go.querySelector('[data-a="nb"]');
      go.classList.toggle('on', !active.login && !!(active.drafts && active.drafts.length));
      const NB = { wait: '신청 중…', mutual: '서로이웃 신청함 ✓', follow: '이웃 추가함 ✓', already: '이미 이웃 ✓' };
      if (active.posted) { post.textContent = '등록했어요 ✓'; post.disabled = true; post.classList.add('done'); }
      else { post.textContent = wantsBuddy() ? `✓ 등록 + ${nbLabel()}` : '✓ 댓글 등록'; post.disabled = !!active.posting; post.classList.remove('done'); }
      const showNb = active.job.relation !== 'buddy' && (!!active.nb || !wantsBuddy() || active.posted);
      nb.hidden = !showNb;
      nb.textContent = NB[active.nb] || `＋ ${nbLabel()}`;
      nb.disabled = !!NB[active.nb];
      nb.classList.toggle('done', !!NB[active.nb] && active.nb !== 'wait');
      placeSoon();
    }
    async function openNb(hold) {
      active.nb = 'wait';
      renderGo();
      // 블로그의 [이웃추가] 버튼을 눌러 네이버 창으로 진행합니다(버튼을 못 찾으면 이웃 추가 창을 직접 열어요)
      const r = await send({ type: 'nbx-cmt-nb-press', blogId: active.post.blogId, nick: active.post.nick || active.job.nick, hold: !!hold });
      if (r && r.ok) { toast(r.auto ? `[이웃추가]를 눌렀어요 — ${nbLabel()}까지 진행해요` : '이웃 추가 창을 열었어요. 메시지를 확인하고 신청을 눌러 주세요.'); return true; }
      if (r && r.error === 'already') { active.nb = 'already'; renderGo(); toast('이미 이웃이거나 신청한 블로그예요'); return false; }
      active.nb = '';
      renderGo();
      toast(r && r.error === 'day-limit' ? '오늘은 이웃 신청을 충분히 했어요(하루 50개).' : '이웃 추가 창을 열지 못했어요.');
      return false;
    }
    // 서로이웃 신청 결과(이웃 추가 창이 알려 줌)
    let nbTimer = null;
    function onNbResult(m) {
      if (!active || String(m.blogId).toLowerCase() !== String(active.post.blogId || '').toLowerCase()) return;
      clearTimeout(nbTimer);
      const ok = m.result === 'mutual' || m.result === 'follow' || m.result === 'already';
      active.nb = ok ? m.result : '';
      const T = { mutual: '서로이웃 신청을 보냈어요 ✓', follow: '이웃으로 추가했어요 ✓', already: '이미 이웃이거나 신청한 블로그예요', closed: '이웃 추가 창이 닫혔어요', cancel: '이웃 추가 창을 닫았어요' };
      toast(T[m.result] || '서로이웃 신청을 마치지 못했어요');
      renderGo();
      if (active.holdQueue) { if (active.posted) releaseQueue(); else active.nbEarly = true; } // 등록 확인보다 신청이 먼저 끝난 경우
    }
    function releaseQueue() {
      if (!active || !active.holdQueue) return;
      active.holdQueue = false;
      if (active.job.queue) { renderQueue(); send({ type: 'nbx-cmt-queue-posted', blogId: active.post.blogId, logNo: active.post.logNo }); }
    }
    // 등록이 확인되면(입력칸이 비워짐) 기록하고, 연속 소통이면 다음 글로
    function onPosted(hold) {
      const { blogId, logNo } = active.post;
      active.posted = true;
      active.lastFilled = '';
      return send({ type: 'nbx-cmt-posted', blogId, logNo, hold: !!hold }).then((r) => {
        if (r && r.stats) setStats(r.stats);
        if (hostEl && hostEl.isConnected) setStatus(active.job.queue ? (hold ? '등록했어요 ✓ 서로이웃 신청을 마치면 다음 글로 넘어가요.' : active.qview && active.qview.pace ? '등록했어요 ✓ 잠시 쉬었다가 다음 글로 넘어가요.' : '등록했어요 ✓ 곧 다음 글로 넘어가요.') : '등록했어요 ✓ 다음 글도 천천히 읽고 남겨 주세요.', 'ok');
        if (active.job.queue) renderQueue();
        renderGo();
      });
    }
    async function postNow(withBuddy) {
      if (active.posting || active.posted) return;
      // 방금 네이버 [등록]을 직접 눌렀다면 두 번 올라가지 않게 잠시 기다립니다
      if (active.lastTrustedSubmitAt && Date.now() - active.lastTrustedSubmitAt < 4000) { toast('방금 등록을 눌렀어요. 잠시 뒤 결과를 확인해 주세요.'); return; }
      if (!inputOf(active.box)) active.box = await openCommentBox(active.post.logNo);
      if (active.box && active.box.login) { active.login = true; toast('댓글을 쓰려면 네이버에 로그인해 주세요.'); return; }
      const input = inputOf(active.box);
      if (!input) { toast('댓글창을 찾지 못했어요. 글 아래 "댓글"을 눌러 연 뒤 다시 눌러 주세요.'); return; }
      if (!clean(valueOf(input))) {
        const d = active.drafts && active.drafts[active.sel];
        if (!d || !prefill(input, d.text)) { toast('댓글창에 댓글을 넣지 못했어요.'); return; }
        active.lastFilled = d.text;
      }
      const wrap = (active.box && active.box.wrap) || input.closest('.u_cbox_write_wrap, .u_cbox_write_box, .u_cbox_write, .u_cbox') || document;
      let btn = first('submit', wrap) || first('submit');
      // 누를 버튼은 댓글 상자 안의 '등록' 버튼이어야 합니다(다른 버튼을 잘못 누르지 않게)
      if (btn && (!/등록/.test(clean(btn.textContent || btn.value || btn.getAttribute('aria-label') || '')) || !btn.closest('.u_cbox, [id^="naverComment"], .u_cbox_write_wrap'))) btn = null;
      if (!btn || !shown(btn)) { markSubmit(); toast('등록 버튼을 찾지 못했어요. 빨간 테두리 버튼을 직접 눌러 주세요.'); return; }
      active.posting = true;
      renderGo();
      setStatus('등록하는 중…');
      const hold = withBuddy && !!active.job.queue;
      if (hold) active.holdQueue = true;
      // 이웃추가 버튼은 사용자가 누른 직후에 눌러야 네이버 창이 막히지 않아서, 댓글 등록과 함께 바로 시작합니다
      const nbP = withBuddy ? openNb(hold) : null;
      btn.click();
      const gone = await waitFor(() => { const now = findInput(); return now && !clean(valueOf(now)) ? true : null; }, 6000, 250); // 입력칸이 남아 있고 비워졌을 때만 등록으로 봅니다
      active.posting = false;
      if (!gone) { active.holdQueue = false; markSubmit(); setStatus('등록이 확인되지 않았어요. 네이버 안내를 확인하고 [등록]을 직접 눌러 주세요.', 'err'); renderGo(); return; }
      await onPosted(hold);
      if (nbP) {
        const opened = await nbP;
        if (!opened || active.nbEarly) releaseQueue();
        else if (hold) nbTimer = setTimeout(releaseQueue, 40000); // 창에서 끝나지 않아도 40초 뒤에는 다음 글로
      }
    }
    chrome.runtime.onMessage.addListener((m, sender, reply) => {
      if (sender.id !== chrome.runtime.id || !m) return false;
      if (m.type === 'nbx-nb-result') onNbResult(m);
      if (m.type === 'nbx-cmt-whois') {
        // 블로그의 이웃추가 버튼으로 열린 창이 이 글의 닉네임을 물어볼 때(글이 있는 프레임만 대답)
        const p = active ? active.post : postContainer() ? readPost(null) : null;
        if (p && p.blogId) { reply({ blogId: p.blogId, nick: p.nick }); return false; }
      }
      return false;
    });

    // 등록 버튼을 눈에 띄게(누르지는 않음)
    function markSubmit() {
      const b = first('submit');
      if (b && !b.dataset.nbxMark) { b.dataset.nbxMark = '1'; b.style.outline = '3px solid #e83232'; b.style.outlineOffset = '2px'; }
    }
    function renderDrafts() {
      const list = $('.list');
      list.textContent = '';
      (active.drafts || []).forEach((d, i) => {
        const on = i === active.sel && active.copied;
        const it = el('div', 'it' + (on ? ' on' : ''));
        const top = el('div', 'meta');
        top.append(el('span', 'no', String(i + 1)), el('span', 'src', d.source === 'template' ? '템플릿' : (NBX.AI_PROVIDERS[d.source] || {}).label || 'AI'));
        if (on) top.append(el('span', 'badge', '복사됨'));
        const tx = el('p', 'tx', d.text);
        const ac = el('div', 'ac');
        const c = el('button', '', '복사'); c.dataset.a = 'copy'; c.dataset.i = i;
        const p = el('button', '', '댓글창에 넣기'); p.dataset.a = 'put'; p.dataset.i = i;
        ac.append(c, p);
        it.append(top, tx, ac);
        list.append(it);
      });
      placeSoon();
    }

    // 클립보드는 이 탭이 보이고 있을 때만 씁니다. 여러 탭을 열어 두었다가 돌아오면 그 탭의 댓글로 다시 복사합니다
    async function copyNow(text) {
      const r = await send({ type: 'nbx-cmt-copy', text });
      return (r && r.ok) || (await copyLocal(text));
    }
    async function copySelected(reason) {
      const d = active && active.drafts && active.drafts[active.sel];
      if (!d) return false;
      if (document.visibilityState !== 'visible') { active.copied = false; renderDrafts(); return false; }
      active.copied = await copyNow(d.text);
      renderDrafts();
      if (active.copied && reason === 'back') toast(`이 글의 ${active.sel + 1}번 댓글을 다시 복사했어요 — ${PASTE}`);
      return active.copied;
    }
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && active && active.drafts.length && !active.busy) copySelected('back'); });

    let active = null;
    let gen = 0;
    async function generate(opt) {
      const my = ++gen;
      active.busy = true;
      setBusy(true);
      setStatus(opt.mode === 'template' ? '템플릿으로 만드는 중…' : '댓글 만드는 중…');
      const r = await send({ type: 'nbx-cmt-generate', post: active.post, mode: opt.mode, regen: !!opt.regen, relation: active.job.relation });
      if (my !== gen) return;
      active.busy = false;
      setBusy(false);
      if (!r || !r.ok || !r.drafts || !r.drafts.length) { setStatus('댓글을 만들지 못했어요. 다시 만들기를 눌러 주세요.', 'err'); return; }
      active.drafts = r.drafts;
      active.sel = 0;
      const copied = await copySelected();
      const filled = settings.cmt.prefill || active.job.queue ? autoFill(r.drafts[0].text) : false;
      if (filled && active.job.queue) markSubmit();
      setStats(r.stats);
      setNote([r.note, pacing(r.stats)].filter(Boolean).join(' '));
      const ro = (w) => { const c = String(w).charCodeAt(String(w).length - 1); const f = c >= 0xac00 && c <= 0xd7a3 ? (c - 0xac00) % 28 : 0; return w + (f && f !== 8 ? '으로' : '로'); };
      const by = ro(r.providerLabel);
      const where = active.login ? ' 댓글을 쓰려면 네이버에 로그인해 주세요.' : active.box ? '' : ' 댓글창을 찾지 못했어요. 글 아래 "댓글" 버튼을 눌러 주세요(로그인이 풀렸거나 댓글을 닫아 둔 글일 수 있어요).';
      const MOODTXT = { dark: '어두운 글이라 위로하는 말투로', serious: '진중한 글이라 차분하게', fun: '재미있는 글이라 밝게', interesting: '흥미로운 글이라 궁금함을 살려', warm: '따뜻한 글이라 다정하게', info: '' };
      const mt = r.mood ? (r.mood.sub === 'celebrate' ? '축하할 글이라 축하 인사로' : MOODTXT[r.mood.tone] || '') : '';
      const tp = r.mood && r.mood.topicLabel ? ` · 주제: ${r.mood.topicLabel}` : '';
      const moodNote = mt || tp ? `글 분위기: ${r.mood.label}${tp}${mt ? ' — ' + mt + ' 만들었어요' : ''}. ` : '';
      if (moodNote) setNote([moodNote, r.note, pacing(r.stats)].filter(Boolean).join(' '));
      if (filled) setStatus(`${by} 만든 1번을 댓글창에 넣어 두었어요 (복사도 됨).` + where, 'ok');
      else if (copied) setStatus(`${by} 만든 1번이 복사됐어요 — 댓글창에 ${PASTE}` + where, 'ok');
      else setStatus('초안을 만들었어요. 원하는 댓글의 [복사]를 눌러 주세요.' + where);
      if (copied) toast(filled ? '댓글창에 넣어 두었어요' : `댓글이 복사됐어요 — 댓글창에 ${PASTE}`);
      renderGo();
    }

    async function onCardClick(e) {
      const b = e.target.closest('[data-a]');
      if (!b) return;
      const a = b.dataset.a;
      if (a === 'close') { hostEl.remove(); return; }
      if (a === 'min') { e.stopPropagation(); $('.card').classList.add('min'); placeCard(); return; }
      if (a === 'expand') { if ($('.card').classList.contains('min')) { $('.card').classList.remove('min'); placeCard(); } return; }
      if (!active) return;
      if (a === 'tprev' || a === 'tnext') { showTip(a === 'tnext' ? 1 : -1); return; }
      if (a === 'qskip') {
        b.disabled = true;
        const resting = active.qview && active.qview.pace && active.qview.pace.rest;
        const r = await send(resting ? { type: 'nbx-cmt-queue-now', force: true } : { type: 'nbx-cmt-queue-next' });
        if (!r || !r.ok) { b.disabled = false; toast(resting ? '지금은 넘어갈 수 없어요' : '지금은 건너뛸 수 없어요'); }
        return;
      }
      if (a === 'qstop') { const r = await send({ type: 'nbx-cmt-queue-stop' }); if (r && r.view) renderQueue(r.view); return; }
      if (a === 'qresume') { await send({ type: 'nbx-cmt-queue-resume' }); return; }
      // 댓글 등록·서로이웃 신청은 사람이 실제로 누른 클릭일 때만(페이지 스크립트가 누른 클릭은 무시)
      if (a === 'post') { if (e.isTrusted) await postNow(wantsBuddy()); return; }
      if (a === 'nb') { if (e.isTrusted && !active.nb) await openNb(false); return; }
      const i = Number(b.dataset.i);
      const d = active.drafts && active.drafts[i];
      if (a === 'copy' && d) {
        active.sel = i;
        const ok = await copySelected();
        toast(ok ? `${i + 1}번이 복사됐어요 — ${PASTE}` : '복사하지 못했어요. 댓글을 드래그해 복사해 주세요.');
      } else if (a === 'put' && d) {
        if (!inputOf(active.box)) active.box = await openCommentBox(active.post.logNo);
        const ok = prefill(inputOf(active.box), d.text);
        if (ok) active.lastFilled = d.text;
        toast(ok ? '댓글창에 넣었어요. 고친 뒤 등록을 눌러 주세요.' : '댓글창을 찾지 못했어요. 글 아래 "댓글"을 눌러 연 뒤 다시 눌러 주세요.');
      } else if (a === 'regen') generate({ regen: true });
      else if (a === 'tpl') generate({ mode: 'template' });
      else if (a === 'settings') send({ type: 'nbx-open-options' });
      else if (a === 'diag') {
        const text = diagnostics();
        toast((await copyNow(text)) ? '진단 정보가 복사됐어요. 개발자에게 붙여 보내 주세요.' : '복사하지 못했어요.');
      }
    }

    function diagnostics() {
      const desc = (x) => (x ? `${x.tagName.toLowerCase()}${x.id ? '#' + x.id : ''}${typeof x.className === 'string' && x.className.trim() ? '.' + x.className.trim().split(/\s+/).slice(0, 4).join('.') : ''}` : null);
      const cands = qa('[class*="comment" i], [id*="comment" i], [class*="cbox" i], [id^="Comi"], [id^="naverComment"]').filter((x) => !x.closest('#nbx-cmt-host')).slice(0, 30)
        .map((x) => `${desc(x)} "${clean(x.textContent).slice(0, 30)}"`);
      const p = active ? active.post : readPost(null);
      return JSON.stringify({
        tool: 'toyblock-comment', version: chrome.runtime.getManifest().version, url: location.href, ids: ids(), cardInTop: useTop,
        post: { title: p.title, nick: p.nick, sections: p.sections.length, bodyLen: p.body.length },
        found: { container: desc(postContainer()), button: desc(findButton(p.logNo)), area: desc(commentArea()), input: desc(findInput()), hiddenInput: desc(findInput(false)), guide: desc(first('guide')), submit: desc(first('submit')) },
        metas: qa('meta[property]').map((m) => m.getAttribute('property')).slice(0, 30), candidates: cands
      }, null, 1);
    }

    // 등록 기록: 사용자가 직접 누른 등록만, 답글은 빼고, 실제로 올라갔을 때(입력칸이 비워짐)만 셉니다
    let submitHooked = false;
    function watchSubmit() {
      if (submitHooked) return;
      submitHooked = true;
      document.addEventListener('click', (e) => {
        if (!active || !e.isTrusted || !(e.target instanceof Element)) return;
        if (!isSubmit(e.target) || inReply(e.target)) return;
        const input = findInput();
        if (!clean(valueOf(input))) return;
        if (active.posting || active.posted) return;
        active.lastTrustedSubmitAt = Date.now();
        setTimeout(() => {
          const now = findInput();
          if (!now || clean(valueOf(now))) return; // 아직 글이 남아 있으면 등록이 안 된 것으로 봅니다
          if (!active.posted) onPosted(false);
        }, 1500);
      }, true);
    }

    async function start(job) {
      await ready;
      const post = readPost(job);
      active = { job, post, box: null, drafts: [], sel: 0, copied: false, lastFilled: '', login: false, busy: false, posted: false, posting: false, nb: '', holdQueue: false };
      ensureCard();
      $('.card').classList.remove('min');
      $('.list').textContent = '';
      setNote('');
      setStatus('댓글창으로 이동하는 중…');
      if (job.queue) {
        root.querySelector('.qb').classList.remove('on'); renderQueue({ state: 'run' });
        send({ type: 'nbx-cmt-queue-state' }).then((v) => { if (v && v.state && v.state !== 'none' && active && active.job === job) renderQueue(v); });
      }
      renderGo();
      const box = await openCommentBox(post.logNo);
      if (box && box.login) { active.login = true; active.box = null; } else active.box = box;
      await generate({});
      watchSubmit();
    }

    let helloBusy = false;
    async function hello() {
      if (helloBusy) return;
      helloBusy = true;
      try {
        const c = await waitFor(postContainer, 10000, 300);
        if (!c) return;
        const r = await send({ type: 'nbx-cmt-hello', ...ids() });
        if (r && r.job) await start(r.job);
      } finally { helloBusy = false; }
    }
    chrome.runtime.onMessage.addListener((m, sender) => {
      if (sender.id === chrome.runtime.id && m && m.type === 'nbx-cmt-start') hello();
      return false;
    });
    hello();
  }
})();
