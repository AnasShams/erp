<button class="btn ai-fab no-print" type="button" id="ai-open">Ask the assistant</button>
<div class="ai-panel no-print" id="ai-panel" role="dialog" aria-label="Assistant">
    <div class="ai-log" id="ai-log"><div class="ai-msg bot">Hi. Ask how something works, or about your customers, stock, invoices and balances. I can also draft a customer, product or sales order for you to confirm.</div></div>
    <form class="ai-form" id="ai-form">
        <input id="ai-input" maxlength="1000" placeholder="Type a question" autocomplete="off" required>
        <button class="btn" type="submit">Send</button>
    </form>
</div>
<script>
(() => {
    const panel = document.getElementById('ai-panel'), log = document.getElementById('ai-log'), input = document.getElementById('ai-input');
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const post = (url, body) => fetch(url, {method: 'POST', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json'}, body: JSON.stringify(body || {})});
    const add = (text, cls) => { const d = document.createElement('div'); d.className = 'ai-msg ' + cls; d.textContent = text; log.appendChild(d); log.scrollTop = log.scrollHeight; return d; };
    document.getElementById('ai-open').onclick = () => { panel.classList.toggle('open'); input.focus(); };
    const card = (p) => {
        const c = document.createElement('div'); c.className = 'ai-card'; c.textContent = p.summary + ' ';
        const ok = document.createElement('button'); ok.className = 'btn sm'; ok.textContent = 'Confirm';
        const no = document.createElement('button'); no.className = 'btn sm ghost'; no.textContent = 'Dismiss';
        no.onclick = () => c.remove();
        ok.onclick = async () => {
            ok.disabled = no.disabled = true;
            const r = await post('{{ url('ai/confirm') }}/' + p.id);
            const j = await r.json().catch(() => ({ok: false, message: 'Something went wrong.'}));
            c.textContent = (j.ok ? '✓ ' : '✗ ') + (j.message || 'Something went wrong.');
        };
        c.append(ok, ' ', no); log.appendChild(c); log.scrollTop = log.scrollHeight;
    };
    document.getElementById('ai-form').onsubmit = async (e) => {
        e.preventDefault();
        const text = input.value.trim(); if (!text) return;
        input.value = ''; add(text, 'me'); const wait = add('…', 'bot');
        try {
            const r = await post('{{ route('ai.chat') }}', {message: text});
            const j = await r.json();
            wait.textContent = j.reply || j.message || 'The assistant is not available right now.';
            (j.proposals || []).forEach(card);
        } catch (err) { wait.textContent = 'The assistant is not available right now.'; }
    };
})();
</script>
