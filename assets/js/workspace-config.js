(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    const cfg = window.PRTDFTWorkspace;
    if (!cfg) return;
    const form = document.getElementById('prtdft-workspace-form');
    const message = document.getElementById('prtdft-workspace-message');
    const pickers = {};
    const tables = {};
    let dirty = false;
    function fail(text) { message.textContent = text; message.classList.add('prtdft-workspace-error'); }
    async function api(action, data) {
      const payload = new URLSearchParams(Object.assign({action: action, security: cfg.nonce}, data || {}));
      const res = await fetch(cfg.ajaxUrl, {method: 'POST', credentials: 'same-origin', body: payload});
      let answer;
      try { answer = await res.json(); } catch (_) { throw new Error('Sessione scaduta o risposta non valida. Ricarica la pagina.'); }
      if (!res.ok || !answer.success) throw new Error(answer.error || answer.message || 'Operazione non disponibile.');
      return answer;
    }
    function split(value, separator) { return value ? value.split(separator).map(v => v.trim()).filter(Boolean) : []; }
    async function makePicker(inputId, type, hiddenId, separator, single) {
      const input = document.getElementById(inputId);
      if (!input) return;
      const hidden = hiddenId ? document.getElementById(hiddenId) : null;
      const values = hidden ? split(hidden.value, separator) : [];
      const tagify = new Tagify(input, {tagTextProp: 'title', enforceWhitelist: type !== 'words', skipInvalid: true,
        maxTags: single ? 1 : Infinity, dropdown: {enabled: 1, maxItems: 20, searchKeys: ['title','value'], mapValueTo: 'title'},
        whitelist: values.map(value => ({value: value, title: value}))});
      pickers[inputId] = tagify;
      let busy = false;
      tagify.on('change', function () {
        if (hidden) hidden.value = tagify.value.map(t => t.value).join(separator);
        if (!busy) dirty = true;
      });
      if (values.length) {
        busy = true;
        let items = values.map(value => ({value: value, title: value}));
        if (type !== 'words') {
          try { const data = await api('prtdft_workspace_lookup', {type: type, ids: values.join(',')});
            items = values.map(value => data.items.find(t => String(t.value) === String(value)) || {value: value, title: value});
          } catch (e) { fail(e.message); }
        }
        tagify.settings.whitelist = items;
        tagify.addTags(items);
        setTimeout(() => { busy = false; }, 200);
      }
      let timer;
      let sequence = 0;
      if (type !== 'words') tagify.on('input', function (event) {
        clearTimeout(timer);
        const query = String(event.detail.value || '').trim();
        const request = ++sequence;
        if (!query) return;
        timer = setTimeout(async function () {
          tagify.loading(true);
          try { const data = await api('prtdft_workspace_lookup', {type: type, search: query});
            if (request !== sequence) return;
            tagify.settings.whitelist = data.items;
            tagify.whitelist = data.items;
            tagify.loading(false);
            tagify.dropdown.show(query);
          } catch (e) { if (request === sequence) fail(e.message); }
          finally { if (request === sequence) tagify.loading(false); }
        }, 180);
      });
    }
    const listPickers = [
      ['only_cat_titles','collections','only_cat',','], ['only_tag_titles','tags','only_tag',','],
      ['only_brand_titles','brands','only_brand','*|*'], ['only_variant_titles','variants','only_variant',','],
      ['exclude_collections_titles','collections','escl_cat',','], ['exclude_tag_titles','tags','escl_tag',','],
      ['exclude_brand_titles','brands','escl_brand','*|*'], ['exclude_variant_titles','variants','exclude_variant',','],
      ['exclude_words_input','words','escl_word',','], ['exclude_gender_titles','genders','escl_gen',',']
    ];
    listPickers.forEach(p => { makePicker(...p).catch(e => fail(e.message)); });
    function table(spec) {
      const hidden = document.getElementById(spec.hidden);
      const body = document.getElementById(spec.body);
      const add = document.getElementById(spec.add);
      if (!hidden || !body || !add) return;
      const entries = split(hidden.value, '*|*').map(value => {
        const cut = value.indexOf('=|>');
        return {id: value.slice(0, cut), value: value.slice(cut + 3), title: value.slice(0, cut)};
      }).filter(row => spec.type === 'collections' ? row.id !== '' : /^\d+$/.test(row.id));
      tables[spec.hidden] = entries;
      function render() {
        hidden.value = entries.map(row => row.id + '=|>' + row.value).join('*|*');
        body.textContent = '';
        entries.forEach((row, index) => {
          const tr = document.createElement('tr');
          const name = document.createElement('td'); name.textContent = row.title;
          const value = document.createElement('td'); value.textContent = row.value;
          const actions = document.createElement('td');
          const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'rem_button'; remove.textContent = 'Rimuovi';
          remove.addEventListener('click', function () { entries.splice(index, 1); dirty = true; render(); });
          actions.append(remove); tr.append(name, value, actions); body.append(tr);
        });
      }
      makePicker(spec.picker, spec.type || 'variants', null, ',', true).catch(e => fail(e.message));
      if (entries.length) api('prtdft_workspace_lookup', {type: spec.type || 'variants', ids: entries.map(row => row.id).join(',')}).then(data => {
        entries.forEach(row => { const item = data.items.find(t => String(t.value) === row.id); if (item) row.title = item.title; }); render();
      }).catch(e => fail(e.message));
      add.addEventListener('click', function () {
        const chosen = pickers[spec.picker] && pickers[spec.picker].value[0];
        const input = document.getElementById(spec.value);
        const text = input ? input.value.trim() : '';
        if (!chosen || !text || (spec.numeric && (!Number.isFinite(Number(text)) || Number(text) < 1))) {
          fail('Seleziona un elemento esistente e inserisci un valore valido.'); return;
        }
        if (text.includes('*|*') || text.includes('=|>')) { fail('Il testo contiene un separatore non valido.'); return; }
        const id = String(chosen.value);
        const previous = entries.find(row => row.id === id);
        if (previous) { previous.value = text; previous.title = chosen.title; }
        else entries.push({id: id, value: text, title: chosen.title});
        pickers[spec.picker].removeAllTags(); input.value = ''; dirty = true; render();
      });
      render();
    }
    [
      {hidden:'price_per_unit',body:'price_per_unit_table_body',add:'add_custom_unit_btn',picker:'custom_price_unit_variant',value:'custom_unit_input',numeric:true},
      {hidden:'other_titles',body:'custom_titles_table_body',add:'add_custom_title_btn',picker:'custom_title_variant',value:'custom_title_input'},
      {hidden:'other_categories',body:'custom_categories_table_body',add:'add_custom_category_btn',picker:'custom_category_variant',value:'custom_category_input'},
      {hidden:'escl_variants_cat',body:'minvar_rules_tbody',add:'minvar_add_btn',picker:'minvar_collection_titles',value:'minvar_threshold',type:'collections',numeric:true}
    ].forEach(table);
    if (form) { form.addEventListener('input', () => { dirty = true; }); form.addEventListener('submit', () => { dirty = false; }); }
    ['txt','xml'].forEach(type => {
      const button = document.getElementById('copy_' + type + '_link');
      const input = document.getElementById(type + '_feed_link');
      if (button && input) button.addEventListener('click', async function () {
        try { await navigator.clipboard.writeText(input.value); }
        catch (_) { input.select(); document.execCommand('copy'); }
        const tip = document.getElementById('tooltip_' + type); if (tip) { tip.style.visibility = 'visible'; tip.style.opacity = '1'; setTimeout(() => { tip.style.visibility = 'hidden'; }, 1800); }
      });
    });
    const assistantButton = document.getElementById('ai-settings-submit');
    const question = document.getElementById('ai-settings-question');
    const answer = document.getElementById('ai-settings-answer');
    const modal = document.getElementById('ai-settings-confirm-modal');
    const yes = document.getElementById('ai-settings-confirm-yes');
    const no = document.getElementById('ai-settings-confirm-no');
    let pending = '';
    function close() { pending = ''; modal.hidden = true; assistantButton.focus(); }
    assistantButton.addEventListener('click', async function () {
      if (assistantButton.disabled || !modal.hidden) return;
      if (dirty) { answer.hidden = false; answer.textContent = 'Salva le impostazioni modificate prima di usare l’assistente.'; return; }
      assistantButton.disabled = true; answer.hidden = false; answer.textContent = 'Elaborazione...';
      try { const data = await api('prtdft_workspace_ai', {question: question.value.trim()});
        if (dirty || !data.proposal) throw new Error('Verifica le impostazioni e chiedi una nuova anteprima.');
        pending = data.proposal;
        answer.textContent = data.summary; document.getElementById('ai-settings-confirm-question').textContent = data.summary;
        modal.hidden = false; no.focus();
      } catch (e) { answer.textContent = e.message; }
      finally { assistantButton.disabled = false; }
    });
    question.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); assistantButton.click(); } });
    no.addEventListener('click', close);
    modal.querySelector('.ai-settings-modal__backdrop').addEventListener('click', close);
    modal.addEventListener('keydown', event => {
      if (event.key === 'Escape') { event.preventDefault(); close(); }
      if (event.key === 'Tab') { event.preventDefault(); (document.activeElement === no ? yes : no).focus(); }
    });
    yes.addEventListener('click', async function () {
      if (dirty || !pending || yes.disabled) return;
      yes.disabled = true;
      try { await api('prtdft_workspace_ai', {proposal: pending, apply: '1'}); window.location.reload(); }
      catch (e) { answer.textContent = e.message; close(); }
      finally { yes.disabled = false; }
    });
    const today = new Date().toISOString().slice(0,10);
    api('prtdft_workspace_dashboard', {from: today.slice(0,7) + '-01', to: today}).then(data => {
      const el = document.getElementById('tpz-current-month-clicks'); if (el) el.textContent = String(data.summary.clicks_tpz);
    }).catch(() => { const el = document.getElementById('tpz-current-month-clicks'); if (el) el.textContent = 'Non disponibile'; });
    if (cfg.initialMode === 'stats') document.getElementById('tpz-tab-stats').click();
  });
})();
