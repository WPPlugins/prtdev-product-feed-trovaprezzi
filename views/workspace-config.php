<?php if (!defined('ABSPATH')) { exit; } ?>
<div id="tpz-config-section">
    <h1>Configurazione</h1>
    <?php self::render_ai(); ?>
    <form method="POST" id="prtdft-workspace-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" target="_top">
<input type="hidden" name="action" value="prtdft_save_workspace">
<?php wp_nonce_field('prtdft_save_workspace'); ?>

    <!-- Generale -->
    <fieldset>
      <legend>Generale</legend>

      <div class="form-group">
        <label>Escludi in modo automatico i prodotti più cliccati e non venduti nell'ultima settimana</label>
        <select name="auto_exclude_tpz">
          <option value="0" <?php if($auto_exclude_tpz==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($auto_exclude_tpz==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivato, esclude in modo automatico i prodotti che sono stati più cliccati e non venduti nell'ultima settimana, dopo una settimana saranno rimessi nel feed in modo automatico.</small>
      </div>

      <div class="form-group">
        <label>Escludi/Includi prodotti con quantità zero</label>
        <select name="disp0">
          <option value="1" <?php if($disp0=='1') echo 'selected'; ?>>Includi prodotti con quantità = 0</option>
          <option value="2" <?php if($disp0=='2') echo 'selected'; ?>>Escludi prodotti con quantità = 0</option>
        </select>
        <small>Se imposti "Escludi", i prodotti con quantità zero non compariranno nel feed. Ti consigliamo di non includere i prodotti con quantità zero per evitare di ricevere dei click fatturabili senza che l’utente possa finalizzare l'acquisto.</small>
      </div>

      <div class="form-group">
        <label>Quantità minima</label>
        <input type="number" min="0" name="qty" value="<?php echo esc_attr((string)$qty); ?>"/>
        <small>Se il prodotto ha quantità minore di questo valore, viene escluso (se hai scelto "Escludi" prodotti con quantità = 0).</small>
      </div>

      <div class="form-group">
        <label>Quantità sempre positiva</label>
        <input type="hidden" name="qty_positive" value="0"/>
        <input type="checkbox" name="qty_positive" value="1" <?php if($qty_positive==1) echo 'checked'; ?>/>
        <small>Se attivo e la quantità è 0, la quantità è forzata a 10.</small>
      </div>

      <div class="form-group">
        <label>Spese di spedizione fisse</label>
        <input type="number" min="0" step="0.01" name="ship_fixed" value="<?php echo esc_attr((string)$ship_fixed); ?>"/>
        <small>Ti consigliamo di lasciarlo vuoto. Se è compilato, il costo di spedizione sarà un valore fisso. Se non è compilato, il costo di spedizione sarà calcolato in modo automatico.</small>
      </div>

      <div class="form-group">
        <label>Solo prodotti, nessuna variante</label>
        <select name="no_variants">
          <option value="0" <?php if($no_variants==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($no_variants==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivato, ignora le singole varianti e pubblica solo un'offerta per ogni prodotto.</small>
      </div>

      <div class="form-group">
        <label>Aggiungi suffisso al link</label>
        <input type="text" name="suffix" value="<?php echo esc_attr((string)$suffix); ?>"/>
        <small>Esempio: <em>Trovaprezzi</em>. Viene aggiunto come parametro all'URL del prodotto.</small>
      </div>

      <div class="form-group">
        <label>Aggiungi genere a categoria</label>
        <select name="gender_cat">
          <option value="0" <?php if($gender_cat==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($gender_cat==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivato, aggiunge il genere alla categoria, esempio Pantaloni maschile.</small>
      </div>
    </fieldset>

    <!-- Filtri di Selezione -->
    <fieldset>
      <legend>Filtri di Selezione</legend>

      <!-- Solo collezioni -->
      <div class="form-group">
        <label>Solo collezioni</label>
        <input type="text" id="only_cat_titles" placeholder="Inizia a digitare il nome di una collezione esistente..." />
        <input type="hidden" name="only_cat" id="only_cat" value="<?php echo esc_attr((string)$only_cat); ?>" />
        <small>Solo i prodotti appartenenti a queste collezioni saranno inclusi.</small>
      </div>

      <!-- Solo tag -->
      <div class="form-group">
        <label>Solo prodotti con questi tag</label>
        <input type="text" id="only_tag_titles" placeholder="Inizia a digitare il nome di un tag esistente..." />
        <input type="hidden" name="only_tag" id="only_tag" value="<?php echo esc_attr((string)$only_tag); ?>"/>
        <small>Solo i prodotti con almeno uno di questi tag saranno inclusi.</small>
      </div>

      <!-- Solo brand -->
      <div class="form-group">
        <label>Solo prodotti con questi brand</label>
        <input type="text" id="only_brand_titles" placeholder="Inizia a digitare il nome di un brand esistente..." />
        <input type="hidden" name="only_brand" id="only_brand" value="<?php echo esc_attr((string)$only_brand); ?>"/>
        <small>Solo i prodotti con questi brand saranno inclusi.</small>
      </div>

      <!-- Solo varianti -->
      <div class="form-group">
        <label>Solo specifiche varianti</label>
        <!-- Campo di testo per SOLO SPECIFICHE VARIANTI -->
        <input type="text" id="only_variant_titles" placeholder="Inizia a digitare il titolo di una variante esistente..." />
        <!-- Campo nascosto dove salviamo gli ID -->
        <input type="hidden" name="only_variant" id="only_variant" value="<?php echo esc_attr((string)$only_variant); ?>" />
        <small>Solo le varianti elencate saranno aggiunte al feed. Funziona solo se "Solo prodotti, nessuna variante" è "No"</small>
      </div>

      <!-- Range di prezzo -->
      <div class="form-group">
        <label>Range di prezzo</label>
        <select name="range_price" id="range_price">
          <option value="0" <?php if($range_price=='0') echo 'selected'; ?>>Disattivato</option>
          <option value="1" <?php if($range_price=='1') echo 'selected'; ?>>Attivato</option>
        </select>
        <small>Se attivo, filtra i prodotti per prezzo minimo e prezzo massimo.</small>
      </div>

      <!-- Prezzo minimo -->
      <div class="form-group">
        <label>Prezzo minimo</label>
        <input type="number" min="0" step="0.01" name="min_price" id="min_price" value="<?php echo esc_attr((string)$min_price); ?>"/>
        <small>Valore minimo al di sotto del quale i prodotti saranno esclusi dal feed.</small>
      </div>

      <!-- Prezzo massimo -->
      <div class="form-group">
        <label>Prezzo massimo</label>
        <input type="number" min="0" step="0.01" name="max_price_user" id="max_price_user" value="<?php echo esc_attr((string)$max_price_user); ?>"/>
        <small>Valore massimo oltre cui i prodotti saranno esclusi dal feed.</small>
      </div>

      <div class="form-group">
        <label>Gestisci i prodotti da un gestionale esterno</label>
        <select name="qty_not_shopify">
          <option value="0" <?php if($qty_not_shopify==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($qty_not_shopify==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivo e la quantità è 0, forza una quantità positiva.</small>
      </div>

      <div class="form-group">
        <label>Categoria parziale</label>
        <select name="cat_parz">
          <option value="0" <?php if($cat_parz==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($cat_parz==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivo, la categoria è parziale; altrimenti contiene più categorie.</small>
      </div>

      <div class="form-group">
        <label>Categorie da ignorare nel feed</label>
        <textarea
          name="excluded_feed_categories"
          rows="5"
          placeholder="Inserisci una categoria per riga"
        ><?php echo esc_attr((string)$excluded_feed_categories); ?></textarea>
        <small>
          Le categorie indicate saranno rimosse dall'albero categorie.
          Inserisci il titolo esatto di ogni categoria, una per riga.
          Se non resta alcuna categoria valida, il prodotto non sarà aggiunto al feed.
        </small>
      </div>
    </fieldset>

    <!-- Prezzo per unità -->
    <fieldset>
      <legend>Prezzo per unità</legend>

      <div class="form-group">
        <label>Prezzo per unità</label>
        <small>Seleziona la variante e inserisci il numero di unità, poi premi "Aggiungi".<br>Se inserisci 10 in Numero di unità e il prezzo è 10 €, il nuovo prezzo sarà di 1 €.<br>Si applica a casi come una confezione di 10 cialde di caffè e si vuole mostrare il prezzo per singola cialda</small>
        <!-- Campo di testo per la variante con Tagify (cerca varianti) -->
        <input type="text" id="custom_price_unit_variant" placeholder="Inizia a digitare il titolo di una variante esistente..." />
        <!-- Campo di testo per il divisore -->
        <input type="number" min="1" step="0.01" id="custom_unit_input" placeholder="Numero di unità" />
        <button type="button" id="add_custom_unit_btn">Aggiungi</button>
      </div>

      <div class="form-group">
        <div style="overflow-x: auto;">
          <table id="price_per_unit_table" style="border-collapse: collapse; width: 100%; margin-bottom: 10px;" class="custom_table">
            <thead style="background: #f0f0f0; font-weight: bold;">
              <tr>
                <th style="padding: 8px; border: 1px solid #ccc;">Variante</th>
                <th style="padding: 8px; border: 1px solid #ccc;">Numero di unità</th>
                <th style="padding: 8px; border: 1px solid #ccc; width: 100px;">&nbsp;</th>
              </tr>
            </thead>
            <tbody id="price_per_unit_table_body"></tbody>
          </table>
        </div>
      </div>
      
      <!-- Hidden input dove salviamo la stringa finale es: variantID=|>50*|*variantID=|>120 -->
      <input type="hidden" name="price_per_unit" id="price_per_unit" value="<?php echo esc_attr((string)$price_per_unit); ?>" />
    </fieldset>

    <!-- Esclusioni -->
    <fieldset>
      <legend>Esclusioni</legend>

      <div class="form-group">
        <label>Escludi collezioni</label>
        <input type="text" id="exclude_collections_titles" placeholder="Inizia a digitare il nome di una collezione esistente..." />
        <input type="hidden" name="escl_cat" id="escl_cat" value="<?php echo esc_attr((string)$escl_cat); ?>" />
        <small>I prodotti appartenenti a queste collezioni saranno esclusi.</small>
      </div>

      <div class="form-group">
        <label>Escludi tag</label>
        <input type="text" id="exclude_tag_titles" placeholder="Inizia a digitare il nome di un tag esistente..." />
        <input type="hidden" name="escl_tag" id="escl_tag" value="<?php echo esc_attr((string)$escl_tag); ?>" />
        <small>I prodotti con almeno uno di questi tag saranno esclusi.</small>
      </div>

      <div class="form-group">
        <label>Escludi brand</label>
        <input type="text" id="exclude_brand_titles" placeholder="Inizia a digitare il nome di un brand esistente..." />
        <input type="hidden" name="escl_brand" id="escl_brand" value="<?php echo esc_attr((string)$escl_brand); ?>" />
        <small>I prodotti con questi brand saranno esclusi.</small>
      </div>

      <div class="form-group">
          <label>Escludi varianti</label>
          <input type="text" id="exclude_variant_titles" placeholder="Inizia a digitare il titolo di una variante esistente..." />
          <input type="hidden" name="exclude_variant" id="exclude_variant" value="<?php echo esc_attr((string)$escl_prod); ?>" />
          <small>Le varianti elencate saranno escluse.</small>
      </div>

      <div class="form-group">
        <label>Escludi parole chiave</label>
        <input type="text" id="exclude_words_input" placeholder="Digita la parola chiave e premi Invio..." />
        <input type="hidden" name="escl_word" id="escl_word" value="<?php echo esc_attr((string)$escl_word); ?>"/>
        <small>I prodotti che hanno il titolo con all'interno una di queste parole, saranno esclusi.</small>
      </div>

      <div class="form-group">
        <label>Escludi generi (es. Uomo/Donna)</label>
        <input type="text" id="exclude_gender_titles" placeholder="Inizia a digitare il nome di un genere esistente..." />
        <input type="hidden" name="escl_gen" id="escl_gen" value="<?php echo esc_attr((string)$escl_gen); ?>"/>
        <small>I prodotti con questi generi saranno esclusi.</small>
      </div>

      <div class="form-group">
        <label>Escludi varianti per collezione con soglia minima</label>
        <small>Se il prodotto in una di queste collezioni ha meno di N varianti, tutte le sue varianti saranno escluse.</small>

        <!-- stesso pattern degli altri input collezioni -->
        <input type="text" id="minvar_collection_titles" placeholder="Inizia a digitare il nome di una collezione..." />

        <!-- soglia N -->
        <input type="number" id="minvar_threshold" min="1" step="1" placeholder="Soglia (es. 3)" />

        <button type="button" id="minvar_add_btn" style="margin-left:8px;">Aggiungi regola</button>

        <div style="margin-top:10px;">
          <table id="minvar_rules_table" style="width:100%; border-collapse:collapse;">
            <thead>
              <tr>
                <th style="padding:8px; border:1px solid #ccc;">Collezione</th>
                <th style="padding:8px; border:1px solid #ccc; width:210px;">Soglia minima varianti (N)</th>
                <th style="padding:8px; border:1px solid #ccc; width:120px;">&nbsp;</th>
              </tr>
            </thead>
            <tbody id="minvar_rules_tbody"></tbody>
          </table>
        </div>

        <!-- hidden che salva la stringa finale -->
        <input type="hidden" name="escl_variants_cat" id="escl_variants_cat" value="<?php echo esc_attr((string)$escl_variants_cat); ?>" />
      </div>

    </fieldset>

    <!-- Titoli personalizzati -->
    <fieldset>
      <legend>Personalizza</legend>
      <div class="form-group">
        <label>Associa un titolo personalizzato a una variante</label>
        <small>Seleziona la variante e digita il nuovo titolo, poi premi "Aggiungi".</small>
        <input type="text" id="custom_title_variant" placeholder="Inizia a digitare il titolo di una variante esistente..." />
        <input type="text" id="custom_title_input" placeholder="Nuovo titolo..." />
        <button type="button" id="add_custom_title_btn">Aggiungi</button>
      </div>

      <div class="form-group">
        <div style="overflow-x: auto;">
          <table id="custom_titles_table" style="border-collapse: collapse; width: 100%; margin-bottom: 10px;" class="custom_table">
            <thead style="background: #f0f0f0; font-weight: bold;">
              <tr>
                <th style="padding: 8px; border: 1px solid #ccc;">Variante</th>
                <th style="padding: 8px; border: 1px solid #ccc;">Titolo Personalizzato</th>
                <th style="padding: 8px; border: 1px solid #ccc; width: 100px;">&nbsp;</th>
              </tr>
            </thead>
            <tbody id="custom_titles_table_body"></tbody>
          </table>
        </div>
      </div>
      <input type="hidden" name="other_titles" id="other_titles" value="<?php echo esc_attr((string)$other_titles); ?>" />


      <div class="form-group">
        <label>Associa una categoria personalizzata a una variante</label>
        <small>Seleziona la variante e digita la nuova categoria, poi premi "Aggiungi".</small>
        <input type="text" id="custom_category_variant" placeholder="Inizia a digitare il titolo di una variante esistente..." />
        <input type="text" id="custom_category_input" placeholder="Nuova categoria..." />
        <button type="button" id="add_custom_category_btn">Aggiungi</button>
      </div>

      <div class="form-group">
        <div style="overflow-x: auto;">
          <table id="custom_categories_table" style="border-collapse: collapse; width: 100%; margin-bottom: 10px;" class="custom_table">
            <thead style="background: #f0f0f0; font-weight: bold;">
              <tr>
                <th style="padding: 8px; border: 1px solid #ccc;">Variante</th>
                <th style="padding: 8px; border: 1px solid #ccc;">Categoria Personalizzata</th>
                <th style="padding: 8px; border: 1px solid #ccc; width: 100px;">&nbsp;</th>
              </tr>
            </thead>
            <tbody id="custom_categories_table_body"></tbody>
          </table>
        </div>
      </div>
      <input type="hidden" name="other_categories" id="other_categories" value="<?php echo esc_attr((string)$other_categories); ?>" />
      

      <div class="form-group">
        <label>SKU in Codice Interno</label>
        <select name="code_interno">
          <option value="NULL" <?php if($code_interno=='NULL') echo 'selected'; ?>>No</option>
          <option value="sku" <?php if($code_interno=='sku') echo 'selected'; ?>>Si</option>
        </select>
        <small>Imposta lo sku nel codice interno.</small>
      </div>

      <div class="form-group">
        <label>Origine Minsan</label>
        <select name="minsan">
          <option value="NULL" <?php if($minsan=='NULL') echo 'selected'; ?>>Nessuna</option>
          <option value="sku" <?php if($minsan=='sku') echo 'selected'; ?>>SKU</option>
          <option value="metafield" <?php if($minsan=='metafield') echo 'selected'; ?>>Metafield variante custom.minsan</option>
        </select>
        <small>Scegli da quale campo recuperare il codice Minsan.</small>
      </div>

      <div class="form-group">
        <label>Aggiunta percentuale al prezzo</label>
        <input type="number" min="0" step="0.01" name="add_perc_price" value="<?php echo esc_attr((string)$add_perc_price); ?>"/>
        <small>Utile ai negozi che hanno i prezzi senza IVA. Aggiungi una maggiorazione al prezzo (ad esempio se inserisci 10 incrementa il prezzo del 10% a tutti i prodotti).</small>
      </div>

      <div class="form-group">
        <label>Aggiunta percentuale alla spedizione</label>
        <input type="number" min="0" step="0.01" name="add_perc_ship" value="<?php echo esc_attr((string)$add_perc_ship); ?>"/>
        <small>Utile ai negozi che hanno i costi di spedizione senza IVA. Aggiungi una maggiorazione al costo di spedizione (ad esempio se inserisci 10 incrementa i costi di spedizione del 10%).</small>
      </div>

      <div class="form-group">
        <label>Aggiungi colore al titolo</label>
        <select name="inc_color_title">
          <option value="0" <?php if($inc_color_title==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($inc_color_title==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivo, aggiunge il colore nel titolo del prodotto.</small>
      </div>

      <div class="form-group">
        <label>Aggiungi taglia al titolo</label>
        <select name="inc_size_title">
          <option value="0" <?php if($inc_size_title==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($inc_size_title==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivo, aggiunge la taglia nel titolo del prodotto.</small>
      </div>

      <div class="form-group">
        <label>Aggiungi titolo variante</label>
        <select name="inc_variant_title">
          <option value="0" <?php if($inc_variant_title==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($inc_variant_title==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivo, aggiunge il titolo della variante al titolo principale.</small>
      </div>

      <div class="form-group">
        <label>Aggiungi peso nel titolo</label>
        <select name="inc_weight_title">
          <option value="0" <?php if($inc_weight_title==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($inc_weight_title==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivo, aggiunge il peso del prodotto nel titolo.</small>
      </div>

      <div class="form-group">
        <label>Aggiungi titolo in descrizione se vuota</label>
        <select name="title_in_description">
          <option value="0" <?php if($title_in_description==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($title_in_description==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se la descrizione è vuota, usa il titolo come descrizione.</small>
      </div>
    </fieldset>

    <!-- Peso e Raggruppamenti -->
    <fieldset>
      <legend>Peso e Raggruppamenti</legend>

      <div class="form-group">
        <label>Unità di peso</label>
        <input type="text" name="type_weight" value="<?php echo esc_attr((string)$type_weight); ?>"/>
        <small>Esempio: "kg", "gr". Usato quando aggiungi il peso nel titolo.</small>
      </div>

      <div class="form-group">
        <label>Divisore del peso</label>
        <input type="number" required min="1" step="0.01" name="div_weight" value="<?php echo esc_attr((string)$div_weight); ?>"/>
        <small>Divide il peso (es: 1000 per passare da grammi a kg).</small>
      </div>

      <div class="form-group">
        <label>Raggruppa per colore</label>
        <select name="group_color">
          <option value="0" <?php if($group_color==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($group_color==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivo, le varianti di colore vengono aggregate in un'unica offerta.</small>
      </div>

      <div class="form-group">
        <label>Raggruppa per taglia</label>
        <select name="group_size">
          <option value="0" <?php if($group_size==0) echo 'selected'; ?>>No</option>
          <option value="1" <?php if($group_size==1) echo 'selected'; ?>>Si</option>
        </select>
        <small>Se attivo, le varianti di taglia vengono aggregate in un'unica offerta.</small>
      </div>

      <div class="form-group">
        <label>Includi campo peso nel feed?</label>
        <input type="hidden" name="inc_weight_field_feed" value="0"/>
        <input type="checkbox" name="inc_weight_field_feed" value="1"
          <?php if($inc_weight_field_feed==1) echo 'checked'; ?>/>
        <small>Se selezionato, verrà aggiunta la colonna "Peso" nel feed.</small>
      </div>
    </fieldset>

    <input type="hidden" name="locale" value="<?php echo esc_attr((string)$lang); ?>">

    <div class="save-settings-container">
      <input type="submit" value="Salva impostazioni" class="save_settings_feed" />
    </div>
</form>
</div>
