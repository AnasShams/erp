<button class="btn ai-fab no-print" type="button" id="ai-open">{{ __('Ask the assistant') }}</button>
<div class="ai-panel no-print" id="ai-panel" role="dialog" aria-label="{{ __('Assistant') }}">
    <div class="ai-log" id="ai-log"><div class="ai-msg bot">{{ __('Hi. Ask how something works, or about your customers, stock, invoices and balances. I can also draft a customer, product or sales order for you to confirm.') }}</div></div>
    <form class="ai-form" id="ai-form">
        <input id="ai-input" maxlength="1000" placeholder="{{ __('Type a question') }}" autocomplete="off" required>
        <button class="btn" type="submit">{{ __('Send') }}</button>
    </form>
</div>
<script>
(() => {
    const panel = document.getElementById('ai-panel'), log = document.getElementById('ai-log'), input = document.getElementById('ai-input');
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    // Kept in this browser tab only (gone when the tab closes or the person signs out), so it survives page changes.
    const KEY = 'ai-chat-{{ auth()->id() }}';
    let state = {open: false, items: []};
    try { state = Object.assign(state, JSON.parse(sessionStorage.getItem(KEY) || '{}')); } catch (e) {}
    const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {} };
    const post = (url, body) => fetch(url, {method: 'POST', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json'}, body: JSON.stringify(body || {})});
    const scroll = () => { log.scrollTop = log.scrollHeight; };

    const bubble = (item) => { const d = document.createElement('div'); d.className = 'ai-msg ' + item.k; d.textContent = item.t; log.appendChild(d); return d; };
    const card = (item) => {
        const c = document.createElement('div'); c.className = 'ai-card'; log.appendChild(c);
        if (item.done) { c.textContent = item.done; return; }
        c.textContent = item.s + ' ';
        const ok = document.createElement('button'); ok.className = 'btn sm'; ok.textContent = 'Confirm';
        const no = document.createElement('button'); no.className = 'btn sm ghost'; no.textContent = 'Dismiss';
        no.onclick = () => { state.items = state.items.filter(x => x !== item); save(); c.remove(); };
        ok.onclick = async () => {
            ok.disabled = no.disabled = true;
            const r = await post('{{ url('ai/confirm') }}/' + item.id);
            const j = await r.json().catch(() => ({ok: false, message: 'Something went wrong.'}));
            item.done = (j.ok ? '✓ ' : '✗ ') + (j.message || 'Something went wrong.');
            save(); c.textContent = item.done;
        };
        c.append(ok, ' ', no);
    };
    const draw = (item) => item.k === 'card' ? card(item) : bubble(item);
    const open = (yes) => { state.open = yes; panel.classList.toggle('open', yes); save(); if (yes) { scroll(); input.focus(); } };

    // A reply that was still on its way when the page changed is lost; say so instead of showing "...".
    state.items.forEach(i => { if (i.k === 'bot' && i.t === '…') i.t = 'That reply was interrupted by a page change. Please ask again.'; });
    state.items.forEach(draw);
    panel.classList.toggle('open', !!state.open); scroll();

    document.getElementById('ai-open').onclick = () => open(!panel.classList.contains('open'));
    document.querySelectorAll('form[action$="/logout"]').forEach(f => f.addEventListener('submit', () => sessionStorage.removeItem(KEY)));

    document.getElementById('ai-form').onsubmit = async (e) => {
        e.preventDefault();
        const text = input.value.trim(); if (!text) return;
        input.value = '';
        const me = {k: 'me', t: text}, wait = {k: 'bot', t: '…'};
        state.items.push(me, wait); save(); draw(me); const el = bubble(wait); scroll();
        try {
            const r = await post('{{ route('ai.chat') }}', {message: text});
            const j = await r.json();
            wait.t = j.reply || j.message || 'The assistant is not available right now.';
            el.textContent = wait.t;
            (j.proposals || []).forEach(p => { const item = {k: 'card', id: p.id, s: p.summary, done: null}; state.items.push(item); card(item); });
        } catch (err) { wait.t = 'The assistant is not available right now.'; el.textContent = wait.t; }
        save(); scroll();
    };
})();
</script>
