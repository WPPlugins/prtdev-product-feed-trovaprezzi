<?php if (!defined('ABSPATH')) { exit; } ?>
<div class="container tpz-app-page">
  <section class="tpz-app-overview">
    <div class="tpz-app-heading">
      <div class="tpz-app-logo-box">
        <img src="<?php echo esc_url(PRTDFT_PLUGIN_URL . 'assets/workspace-logo.png'); ?>" alt="Feed Trovaprezzi" class="tpz-app-logo">
      </div>
      <div>
        <h1 class="tpz-app-title"><span>Feed</span> <span class="tpz-title-accent">Trovaprezzi</span></h1>
        <p class="tpz-app-subtitle">Crea e gestisci feed TXT e XML per Trovaprezzi/Drezzy, con filtri, categorie, attributi, spedizioni e statistiche direttamente da WooCommerce.</p>
      </div>
    </div>
    <div class="tpz-app-actions tpz-top-mode-actions">
      <button type="button" id="tpz-tab-config" class="tpz-primary-action tpz-top-mode-btn tpz-mode-btn tpz-mode-active" data-tpz-mode-target="config">Configura</button>
      <button type="button" id="tpz-tab-stats" class="tpz-secondary-action tpz-top-mode-btn tpz-mode-btn" data-tpz-mode-target="stats">Statistiche</button>
    </div>
  </section>

  <section class="tpz-active-feed">
    <div class="tpz-active-feed-head">
      <div>
        <h2>Feed attivo <span>Attivo</span></h2>
        <p>Feed principale pronto per Trovaprezzi/Drezzy</p>
      </div>
    </div>

    <div class="tpz-active-feed-body">
      <div class="tpz-feed-meta-grid">
        <div class="tpz-feed-meta">
          <small>Nome feed</small>
          <strong><?php echo esc_html(pathinfo((string)$feed_name, PATHINFO_FILENAME)); ?></strong>
        </div>
        <div class="tpz-feed-meta">
          <small>Tipo feed</small>
          <strong>TXT + XML</strong>
        </div>
        <div class="tpz-feed-meta">
          <small>Click del mese</small>
          <strong id="tpz-current-month-clicks">—</strong>
          <span class="tpz-feed-meta-note"><?php echo esc_html($included_clicks . ' click inclusi, poi ' . $overage_rate . ' € per click'); ?></span>
        </div>
        <div class="tpz-feed-meta">
          <small>Stato</small>
          <strong>Pronto</strong>
        </div>
      </div>

      <div class="tpz-feed-url-grid">
        <div class="tpz-feed-url-field">
          <label for="txt_feed_link">Feed URL (TXT)</label>
          <div>
            <input type="text" id="txt_feed_link" value="<?php echo esc_attr($settings['feed_txt_url'] ?? ''); ?>" readonly />
            <button type="button" id="copy_txt_link" class="tpz-copy-action" aria-label="Copia link TXT"><span>⧉</span><span>Copia</span></button>
            <span id="tooltip_txt" class="tooltip">Link feed .txt copiato!</span>
          </div>
        </div>

        <div class="tpz-feed-url-field">
          <label for="xml_feed_link">Feed URL (XML)</label>
          <div>
            <input type="text" id="xml_feed_link" value="<?php echo esc_attr($settings['feed_xml_url'] ?? ''); ?>" readonly />
            <button type="button" id="copy_xml_link" class="tpz-copy-action" aria-label="Copia link XML"><span>⧉</span><span>Copia</span></button>
            <span id="tooltip_xml" class="tooltip">Link feed .xml copiato!</span>
          </div>
        </div>

        <div class="tpz-tour-note">
          <div>
            <strong>Invia il feed a Trovaprezzi</strong>
            <span>Se non l’hai ancora fatto, dopo la generazione puoi inviare il feed dal Tour del Feed di Trovaprezzi.</span>
          </div>
          <a class="tpz-guide-action" href="https://tourdelfeed.trovaprezzi.it/invio-tour-feed" target="_blank" rel="noopener noreferrer">Vai al Tour del Feed</a>
        </div>

        <div class="tpz-feed-update-wrap">
          <?php self::render_feed_update($settings); ?>
        </div>
      </div>
    </div>

    <div class="tpz-support-note">
      <div>
        <strong>Hai bisogno di supporto?</strong>
        <span>Per qualsiasi dubbio puoi contattarci a supportdrezzytrovaprezzi@prtdev.com.</span>
      </div>
      <a class="tpz-guide-action" href="https://prtdev.com/manuale_feed_trovaprezzi_drezzy.html" target="_blank" rel="noopener noreferrer">Apri guida</a>
    </div>
  </section>

  <div class="tpz-app-actions tpz-top-mode-actions tpz-section-mode-actions tpz-persistent-mode-actions">
    <button type="button" class="tpz-primary-action tpz-top-mode-btn tpz-mode-btn tpz-mode-active" data-tpz-mode-target="config">Configura</button>
    <button type="button" class="tpz-secondary-action tpz-top-mode-btn tpz-mode-btn" data-tpz-mode-target="stats">Statistiche</button>
  </div>

  