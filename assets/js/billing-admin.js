(function () {
  if (typeof PRTDFTBilling === 'undefined') return;

  const statusBox = document.getElementById('prtdft-subscription-status');
  const fiscalForm = document.getElementById('prtdft-fiscal-form');
  const fiscalStatus = document.getElementById('prtdft-fiscal-status');
  const checkoutBtn = document.getElementById('prtdft-start-checkout');
  const portalBtn = document.getElementById('prtdft-open-portal');
  const modal = document.getElementById('prtdft-stripe-modal');
  const modalClose = document.getElementById('prtdft-stripe-modal-close');
  const modalMessage = document.getElementById('prtdft-stripe-modal-message');
  const checkoutContainer = document.getElementById('prtdft-stripe-checkout-container');
  let regenTriggered = false;
  let checkoutInstance = null;
  let stripeInstance = null;

  async function apiPost(endpoint, payload) {
    const response = await fetch(PRTDFTBilling.baseApi + endpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-API-Token': PRTDFTBilling.apiToken
      },
      body: JSON.stringify(Object.assign({ shop_id: PRTDFTBilling.shopId }, payload || {})),
      credentials: 'omit'
    });
    const data = await response.json();
    if (!response.ok || !data.success) {
      if (data && data.errors && typeof data.errors === 'object') {
        const firstError = Object.values(data.errors)[0];
        throw new Error(firstError || data.message || 'Request failed');
      }
      throw new Error((data && data.message) ? data.message : 'Request failed');
    }
    return data;
  }

  async function triggerFeedRegeneration() {
    if (regenTriggered) return;
    regenTriggered = true;
    try {
      const form = new FormData();
      form.append('action', 'prtdft_regenerate_feed_after_activation');
      form.append('nonce', PRTDFTBilling.regenNonce);
      await fetch(PRTDFTBilling.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: form
      });
    } catch (e) {}
  }

  async function loadStatus() {
    try {
      const data = await apiPost('subscription_status.php', {});
      const sub = data.subscription || {};
      const estimate = data.estimate || {};
      var statusText = sub.status || 'inactive';
      var trialNote = '';
      if (statusText === 'trialing') {
        statusText = 'trialing (prova gratuita attiva)';
        trialNote = '<p><strong>Prova gratuita:</strong> 14 giorni. Nessun addebito durante il trial.</p>';
      }

      if (statusBox) {
        statusBox.innerHTML = ''
          + '<p><strong>Stato:</strong> ' + statusText + '</p>'
          + '<p><strong>Piano:</strong> ' + ((data.plan || {}).name || '-') + '</p>'
          + '<p><strong>Anagrafica fiscale completa:</strong> ' + (data.fiscal_profile_completed ? 'Si' : 'No') + '</p>'
          + '<p><strong>Periodo corrente:</strong> ' + (estimate.period_start || '-') + ' -> ' + (estimate.period_end || '-') + '</p>'
          + '<p><strong>Click ciclo:</strong> ' + (estimate.total_clicks || 0) + '</p>'
          + '<p><strong>Click eccedenti:</strong> ' + (estimate.billable_clicks || 0) + '</p>'
          + '<p><strong>Importo stimato:</strong> € ' + Number(estimate.total_amount || 0).toFixed(2) + '</p>'
          + trialNote
          + '<p><strong>Feed abilitato:</strong> ' + (sub.can_generate_feed ? 'Si' : 'No') + '</p>';
      }

      if (sub.can_generate_feed) {
        triggerFeedRegeneration();
      }

      return data;
    } catch (e) {
      if (statusBox) {
        statusBox.textContent = e.message;
      }
      throw e;
    }
  }

  async function loadFiscalProfile() {
    try {
      const data = await apiPost('get_fiscal_profile.php', {});
      const profile = data.profile || {};
      if (!fiscalForm) return;
      Object.keys(profile).forEach(function (key) {
        const field = fiscalForm.querySelector('[name="' + key + '"]');
        if (field) field.value = profile[key] || '';
      });
    } catch (e) {}
  }

  async function destroyCheckout() {
    if (checkoutInstance && typeof checkoutInstance.destroy === 'function') {
      try { checkoutInstance.destroy(); } catch (e) {}
    }
    checkoutInstance = null;
    checkoutContainer.innerHTML = '';
  }

  async function closeModal() {
    await destroyCheckout();
    if (modal) modal.style.display = 'none';
    document.body.style.overflow = '';
  }

  async function openModal() {
    if (!modal) return;
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    modalMessage.textContent = PRTDFTBilling.messages.loading;
    checkoutContainer.innerHTML = '';
  }

  async function waitForSubscriptionActivation() {
    const maxAttempts = 20;
    for (let attempt = 1; attempt <= maxAttempts; attempt++) {
      try {
        const data = await loadStatus();
        const sub = (data && data.subscription) ? data.subscription : {};
        if (sub && sub.can_generate_feed) {
          return true;
        }
      } catch (e) {}

      modalMessage.textContent = 'Pagamento completato. Aggiornamento stato abbonamento... (' + attempt + '/' + maxAttempts + ')';
      await new Promise(function (resolve) { setTimeout(resolve, 1500); });
    }
    return false;
  }

  async function startEmbeddedCheckout() {
    if (typeof window.Stripe === 'undefined') {
      throw new Error('Stripe.js non è disponibile.');
    }

    await openModal();
    const choice = selectedPlan();
    const data = await apiPost('create_checkout_session.php', Object.assign({ embedded: true }, choice));

    if (!data.client_secret || !data.publishable_key) {
      throw new Error('Risposta Stripe incompleta.');
    }

    stripeInstance = window.Stripe(data.publishable_key);

    const fetchClientSecret = async function () {
      return data.client_secret;
    };

    const handleComplete = async function () {
      modalMessage.textContent = 'Pagamento completato. Aggiornamento stato abbonamento...';
      await destroyCheckout();

      const activated = await waitForSubscriptionActivation();

      if (activated) {
        await triggerFeedRegeneration();
        modalMessage.textContent = 'Abbonamento attivo. Reindirizzamento al passaggio successivo...';
        setTimeout(function () {
          window.location.href = 'admin.php?page=prtdev-product-feed-trovaprezzi';
        }, 900);
        return;
      }

      modalMessage.textContent = 'Pagamento completato. Lo stato verra aggiornato a breve. Ricarico la pagina...';
      setTimeout(function () {
        window.location.href = 'admin.php?page=prtdev-product-feed-trovaprezzi';
      }, 1200);
    };

    checkoutInstance = await stripeInstance.initEmbeddedCheckout({
      fetchClientSecret: fetchClientSecret,
      onComplete: handleComplete
    });

    modalMessage.textContent = 'Checkout Stripe integrato nel plugin';
    checkoutInstance.mount('#prtdft-stripe-checkout-container');
  }

  const planConsent = document.getElementById('prtdft-plan-consent');
  const planConsentText = document.getElementById('prtdft-plan-consent-text');
  function updatePlanConsent() {
    const radio = document.querySelector('input[name="prtdft_plan"]:checked');
    if (!radio || !planConsent || !planConsentText) return;
    planConsentText.textContent = radio.value === 'complete'
      ? 'Confermo il costo di 9 € al mese e accetto il costo di 0,03 € per click oltre i 300 inclusi per ciclo mensile.'
      : 'Confermo il costo di 9 € al mese.';
    planConsent.checked = false;
    planConsent.dataset.plan = radio.value;
  }
  document.querySelectorAll('input[name="prtdft_plan"]').forEach(function (radio) {
    radio.addEventListener('change', updatePlanConsent);
  });
  updatePlanConsent();

  function selectedPlan() {
    const radio = document.querySelector('input[name="prtdft_plan"]:checked');
    const consent = document.getElementById('prtdft-plan-consent');
    if (!radio || !consent || !consent.checked || consent.dataset.plan !== radio.value) throw new Error('Scegli il piano e conferma i relativi costi.');
    return {plan_code: radio.value, plan_consent: true};
  }

  const changePlan = document.getElementById('prtdft-change-plan');
  if (changePlan) changePlan.addEventListener('click', async function () {
    const message = document.getElementById('prtdft-plan-status');
    try {
      const choice = selectedPlan();
      changePlan.disabled = true;
      message.textContent = 'Aggiornamento del piano...';
      await apiPost('change_plan.php', Object.assign(choice, {request_id: crypto.randomUUID()}));
      message.textContent = 'Piano aggiornato. Ricaricamento...';
      window.location.reload();
    } catch (e) {
      message.textContent = e.message;
      changePlan.disabled = false;
    }
  });

  if (fiscalForm) {
    fiscalForm.addEventListener('submit', async function (event) {
      event.preventDefault();
      const formData = new FormData(fiscalForm);
      const payload = {};
      for (const [key, value] of formData.entries()) payload[key] = String(value || '').trim();
      fiscalStatus.textContent = 'Salvataggio...';
      try {
        await apiPost('save_fiscal_profile.php', payload);
        fiscalStatus.textContent = 'Anagrafica fiscale salvata correttamente. Caricamento passaggio successivo...';
        window.location.href = 'admin.php?page=prtdev-product-feed-trovaprezzi-billing';
      } catch (e) {
        fiscalStatus.textContent = e.message;
      }
    });
  }

  if (checkoutBtn) {
    checkoutBtn.addEventListener('click', async function () {
      try {
        selectedPlan();
        checkoutBtn.disabled = true;
        await startEmbeddedCheckout();
      } catch (e) {
        alert(e.message);
        closeModal();
      } finally { checkoutBtn.disabled = false; }
    });
  }

  if (portalBtn) {
    portalBtn.addEventListener('click', async function () {
      try {
        const data = await apiPost('create_portal_session.php', {});
        if (data.url) {
          window.location.href = data.url;
        }
      } catch (e) {
        alert(e.message);
      }
    });
  }

  if (modalClose) {
    modalClose.addEventListener('click', function () {
      closeModal();
    });
  }

  if (modal) {
    modal.addEventListener('click', function (event) {
      if (event.target === modal) {
        closeModal();
      }
    });
  }

  loadStatus();
  loadFiscalProfile();
})();
