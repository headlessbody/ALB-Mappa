<?php
/**
 * Plugin Name: Attività Mappa (Leaflet + CPT)
 * Description: Registra il CPT "Attività" con tassonomia gerarchica e shortcode [attivita_mappa] per mostrare una mappa Leaflet con clustering e geolocalizzazione.
 * Version: 1.2.13
 * Author: Junie (JetBrains)
 * Text Domain: attivita-mappa
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) { exit; }

class AM_Attivita_Mappa_Plugin {
    const POST_TYPE = 'attivita';
    const TAXONOMY = 'attivita_categoria';
    const VERSION = '1.2.13';

    public function __construct() {
        add_action('init', [$this, 'load_textdomain']);
        add_action('init', [$this, 'register_post_type_and_tax']);
        add_action('add_meta_boxes', [$this, 'register_meta_boxes']);
        add_action('save_post', [$this, 'save_meta_boxes']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('admin_menu', [$this, 'register_admin_pages']);
        // Shortcodes
        add_shortcode('attivita_mappa', [$this, 'shortcode_attivita_mappa']);
        add_shortcode('attivita_categorie', [$this, 'shortcode_attivita_categorie']);
        // Field shortcodes for Elementor templates / content
        add_shortcode('attivita_field', [$this, 'shortcode_attivita_field']);
        add_shortcode('attivita_address', [$this, 'shortcode_attivita_address']);
        add_shortcode('attivita_website', [$this, 'shortcode_attivita_website']);
        add_shortcode('attivita_email', [$this, 'shortcode_attivita_email']);
        add_shortcode('attivita_phone', [$this, 'shortcode_attivita_phone']);
        add_shortcode('attivita_instagram', [$this, 'shortcode_attivita_instagram']);
        add_shortcode('attivita_facebook', [$this, 'shortcode_attivita_facebook']);
        add_shortcode('attivita_categories', [$this, 'shortcode_attivita_categories_field']);
        add_shortcode('attivita_permalink', [$this, 'shortcode_attivita_permalink']);
        add_shortcode('attivita_title', [$this, 'shortcode_attivita_title']);
        add_shortcode('attivita_excerpt', [$this, 'shortcode_attivita_excerpt']);
        add_shortcode('attivita_directions', [$this, 'shortcode_attivita_directions']);
        add_shortcode('attivita_gallery', [$this, 'shortcode_attivita_gallery']);
        // Button: Scheda completa (open activity page)
        add_shortcode('attivita_scheda_completa', [$this, 'shortcode_attivita_scheda_completa']);
        // Orari shortcode
        add_shortcode('attivita_orari', [$this, 'shortcode_attivita_orari']);
        
        // Admin: columns for taxonomy list to show category image
        add_filter('manage_edit-' . self::TAXONOMY . '_columns', function($cols){
            $new = [];
            foreach($cols as $k=>$v){
                if($k === 'cb'){ $new[$k] = $v; $new['am_icon'] = __('Icona', 'attivita-mappa'); }
                else { $new[$k] = $v; }
            }
            if(!isset($new['am_icon'])){ $new['am_icon'] = __('Icona', 'attivita-mappa'); }
            return $new;
        });
        add_filter('manage_' . self::TAXONOMY . '_custom_column', function($content, $column_name, $term_id){
            if($column_name === 'am_icon'){
                $url = get_term_meta($term_id, 'am_marker_icon', true);
                if($url){
                    $content = '<img src="'.esc_url($url).'" alt="" style="width:24px;height:24px;object-fit:contain;" />';
                } else {
                    $content = '&mdash;';
                }
            }
            return $content;
        }, 10, 3);
        add_filter('manage_edit-' . self::TAXONOMY . '_sortable_columns', function($cols){ $cols['am_icon'] = false; return $cols; });
    }

    public function load_textdomain() {
        load_plugin_textdomain('attivita-mappa', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    /**
     * TranslatePress helper: register and translate dynamic strings (like taxonomy term names).
     */
    private function trp_translate($string, $name = '') {
        $original = (string) $string;
        $context = (string) $name;

        // 1) Check our own per-term translations first if a taxonomy context is provided
        // Context format used elsewhere: "taxonomy:{tax}|slug:{slug}"
        if ($context && strpos($context, 'taxonomy:') === 0) {
            // Parse taxonomy and slug
            $tax = '';
            $slug = '';
            $parts = explode('|', $context);
            foreach ($parts as $p) {
                $p = trim($p);
                if (strpos($p, 'taxonomy:') === 0) { $tax = substr($p, strlen('taxonomy:')); }
                if (strpos($p, 'slug:') === 0) { $slug = substr($p, strlen('slug:')); }
            }
            if ($tax && $slug) {
                // Find term by slug to get term_id, then lookup translations
                $term = get_term_by('slug', $slug, $tax);
                if ($term && !is_wp_error($term)) {
                    $opts = get_option('am_term_translations', []);
                    $lang = $this->get_current_language();
                    if (isset($opts[$term->term_id]) && isset($opts[$term->term_id][$lang]) && $opts[$term->term_id][$lang] !== '') {
                        return (string) $opts[$term->term_id][$lang];
                    }
                }
            }
        }

        // 2) Register string with TranslatePress (if active) to allow visual translation
        if (function_exists('do_action')) {
            do_action('trp_register_string', $original, 'attivita-mappa', ($context ? $context : $original), false);
        }

        // 3) Try TranslatePress filter (including our backend translations page via filter_trp_translate_string)
        if (function_exists('apply_filters')) {
            $translated = apply_filters('trp_translate_string', $original, 'attivita-mappa');
            if (is_string($translated) && $translated !== '') {
                return $translated;
            }
        }
        return $original;
    }

    private function get_current_language(){
        // Try TranslatePress helper first
        if (function_exists('trp_current_language')) {
            $lang = trp_current_language();
            if (is_string($lang) && $lang !== '') return $lang;
        }
        // Try TranslatePress settings
        $settings = get_option('trp_settings', []);
        if (!empty($settings['default-language'])) {
            return $settings['default-language'];
        }
        // Fallback to site locale (first 2 chars)
        $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
        return substr($locale, 0, 2);
    }

    private function get_trp_languages(){
        $langs = [];
        $settings = get_option('trp_settings', []);
        if (!empty($settings['default-language'])) {
            $langs[] = $settings['default-language'];
        }
        if (!empty($settings['publish-languages']) && is_array($settings['publish-languages'])) {
            foreach($settings['publish-languages'] as $l){ if(!in_array($l, $langs, true)) $langs[] = $l; }
        }
        return array_values(array_filter(array_unique($langs)));
    }

    public function register_post_type_and_tax() {
        // CPT Attività
        $labels = [
            'name' => __('Attività', 'attivita-mappa'),
            'singular_name' => __('Attività', 'attivita-mappa'),
            'add_new' => __('Aggiungi nuova', 'attivita-mappa'),
            'add_new_item' => __('Aggiungi nuova Attività', 'attivita-mappa'),
            'edit_item' => __('Modifica Attività', 'attivita-mappa'),
            'new_item' => __('Nuova Attività', 'attivita-mappa'),
            'view_item' => __('Vedi Attività', 'attivita-mappa'),
            'search_items' => __('Cerca Attività', 'attivita-mappa'),
            'not_found' => __('Nessuna Attività trovata', 'attivita-mappa'),
            'not_found_in_trash' => __('Nessuna Attività nel cestino', 'attivita-mappa'),
            'all_items' => __('Tutte le Attività', 'attivita-mappa'),
        ];
        register_post_type(self::POST_TYPE, [
            'labels' => $labels,
            'public' => true,
            'show_in_rest' => true,
            'has_archive' => true,
            'supports' => ['title', 'editor', 'thumbnail'],
            'menu_icon' => 'dashicons-location-alt',
        ]);

        // Tassonomia gerarchica (Categorie / Sotto-categorie)
        $tax_labels = [
            'name'                       => _x('Categorie Attività', 'taxonomy general name', 'attivita-mappa'),
            'singular_name'              => _x('Categoria Attività', 'taxonomy singular name', 'attivita-mappa'),
            'menu_name'                  => __('Categorie Attività', 'attivita-mappa'),
            'all_items'                  => __('Tutte le categorie', 'attivita-mappa'),
            'edit_item'                  => __('Modifica categoria', 'attivita-mappa'),
            'view_item'                  => __('Vedi categoria', 'attivita-mappa'),
            'update_item'                => __('Aggiorna categoria', 'attivita-mappa'),
            'add_new_item'               => __('Aggiungi nuova categoria', 'attivita-mappa'),
            'new_item_name'              => __('Nuovo nome categoria', 'attivita-mappa'),
            'parent_item'                => __('Categoria genitore', 'attivita-mappa'),
            'parent_item_colon'          => __('Categoria genitore:', 'attivita-mappa'),
            'search_items'               => __('Cerca categorie', 'attivita-mappa'),
            'popular_items'              => __('Categorie più usate', 'attivita-mappa'),
            'separate_items_with_commas' => __('Separa le categorie con le virgole', 'attivita-mappa'),
            'add_or_remove_items'        => __('Aggiungi o rimuovi categorie', 'attivita-mappa'),
            'choose_from_most_used'      => __('Scegli tra le più usate', 'attivita-mappa'),
            'not_found'                  => __('Nessuna categoria trovata', 'attivita-mappa'),
            'no_terms'                   => __('Nessuna categoria', 'attivita-mappa'),
            'items_list_navigation'      => __('Navigazione elenco categorie', 'attivita-mappa'),
            'items_list'                 => __('Elenco categorie', 'attivita-mappa'),
            'back_to_items'              => __('Torna alle categorie', 'attivita-mappa'),
            'most_used'                  => _x('Più usate', 'taxonomy', 'attivita-mappa'),
        ];
        register_taxonomy(self::TAXONOMY, [self::POST_TYPE], [
            'labels' => $tax_labels,
            'public' => true,
            'hierarchical' => true,
            'show_ui' => true,
            'show_admin_column' => true,
            'show_in_rest' => true,
        ]);

        // Term meta: marker icon URL per category (taxonomy screen fields)
        add_action(self::TAXONOMY . '_add_form_fields', function(){
            $this_ref = $this; // use outer scope inside closure for language list
            $langs = method_exists($this_ref, 'get_trp_languages') ? $this_ref->get_trp_languages() : [];
            $default_lang = '';
            $settings = get_option('trp_settings', []);
            if (!empty($settings['default-language'])) { $default_lang = $settings['default-language']; }
            ?>
            <div class="form-field term-marker-icon-wrap">
                <label for="am_marker_icon"><?php esc_html_e('Icona marker (URL immagine)', 'attivita-mappa'); ?></label>
                <input type="url" name="am_marker_icon" id="am_marker_icon" value="" />
                <p class="description"><?php esc_html_e('Inserisci l\'URL di un\'immagine da usare come icona per i marker di questa categoria. Consigliato ~32x32px con sfondo trasparente.', 'attivita-mappa'); ?></p>
                <p><button type="button" class="button am-marker-icon-upload"><?php esc_html_e('Scegli immagine', 'attivita-mappa'); ?></button></p>
            </div>
            <?php if(!empty($langs) && count($langs) > 1): ?>
            <div class="form-field term-translations-wrap">
                <label><?php esc_html_e('Traduzioni nome categoria (TranslatePress)', 'attivita-mappa'); ?></label>
                <?php foreach($langs as $code): if($code === $default_lang) continue; ?>
                    <div style="margin-bottom:6px;">
                        <span style="display:inline-block;min-width:80px;font-weight:600;"><?php echo esc_html(strtoupper($code)); ?></span>
                        <input type="text" name="am_term_translations[<?php echo esc_attr($code); ?>]" value="" class="regular-text" placeholder="<?php esc_attr_e('Nome tradotto', 'attivita-mappa'); ?>" />
                    </div>
                <?php endforeach; ?>
                <p class="description"><?php esc_html_e('Compila le traduzioni del nome della categoria per le lingue pubblicate.', 'attivita-mappa'); ?></p>
            </div>
            <?php endif; ?>
            <?php
        });
        add_action(self::TAXONOMY . '_edit_form_fields', function($term){
            $val = get_term_meta($term->term_id, 'am_marker_icon', true);
            $this_ref = $this; $langs = method_exists($this_ref, 'get_trp_languages') ? $this_ref->get_trp_languages() : [];
            $default_lang = '';
            $settings = get_option('trp_settings', []);
            if (!empty($settings['default-language'])) { $default_lang = $settings['default-language']; }
            $stored = get_option('am_term_translations', []);
            ?>
            <tr class="form-field term-marker-icon-wrap">
                <th scope="row"><label for="am_marker_icon"><?php esc_html_e('Icona marker (URL immagine)', 'attivita-mappa'); ?></label></th>
                <td>
                    <input type="url" name="am_marker_icon" id="am_marker_icon" value="<?php echo esc_attr($val); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e('Inserisci o seleziona un\'immagine (circa 32x32px).', 'attivita-mappa'); ?></p>
                    <p><button type="button" class="button am-marker-icon-upload"><?php esc_html_e('Scegli immagine', 'attivita-mappa'); ?></button></p>
                </td>
            </tr>
            <?php if(!empty($langs) && count($langs) > 1): ?>
            <tr class="form-field term-translations-wrap">
                <th scope="row"><?php esc_html_e('Traduzioni nome categoria', 'attivita-mappa'); ?></th>
                <td>
                    <?php foreach($langs as $code): if($code === $default_lang) continue; $val_tr = isset($stored[$term->term_id][$code]) ? $stored[$term->term_id][$code] : ''; ?>
                        <div style="margin:4px 0;">
                            <span style="display:inline-block;min-width:80px;font-weight:600;"><?php echo esc_html(strtoupper($code)); ?></span>
                            <input type="text" name="am_term_translations[<?php echo esc_attr($code); ?>]" value="<?php echo esc_attr($val_tr); ?>" class="regular-text" placeholder="<?php esc_attr_e('Nome tradotto', 'attivita-mappa'); ?>" />
                        </div>
                    <?php endforeach; ?>
                    <p class="description"><?php esc_html_e('Compila le traduzioni del nome della categoria per le lingue pubblicate (TranslatePress).', 'attivita-mappa'); ?></p>
                </td>
            </tr>
            <?php endif; ?>
            <?php
        });
        add_action('created_' . self::TAXONOMY, function($term_id){
            if(isset($_POST['am_marker_icon'])){
                update_term_meta($term_id, 'am_marker_icon', esc_url_raw(wp_unslash($_POST['am_marker_icon'])));
            }
            if(isset($_POST['am_term_translations']) && is_array($_POST['am_term_translations'])){
                $opts = get_option('am_term_translations', []);
                foreach($_POST['am_term_translations'] as $lang => $value){
                    $lang = sanitize_text_field($lang);
                    $value = sanitize_text_field($value);
                    if($value !== ''){ $opts[$term_id][$lang] = $value; }
                    else { if(isset($opts[$term_id][$lang])) unset($opts[$term_id][$lang]); }
                }
                update_option('am_term_translations', $opts);
            }
        });
        add_action('edited_' . self::TAXONOMY, function($term_id){
            if(isset($_POST['am_marker_icon'])){
                update_term_meta($term_id, 'am_marker_icon', esc_url_raw(wp_unslash($_POST['am_marker_icon'])));
            }
            if(isset($_POST['am_term_translations']) && is_array($_POST['am_term_translations'])){
                $opts = get_option('am_term_translations', []);
                foreach($_POST['am_term_translations'] as $lang => $value){
                    $lang = sanitize_text_field($lang);
                    $value = sanitize_text_field($value);
                    if($value !== ''){ $opts[$term_id][$lang] = $value; }
                    else { if(isset($opts[$term_id][$lang])) unset($opts[$term_id][$lang]); }
                }
                update_option('am_term_translations', $opts);
            }
        });
    }

    public function register_meta_boxes() {
        add_meta_box('am_dati_attivita', __('Dati Attività', 'attivita-mappa'), [$this, 'render_meta_box'], self::POST_TYPE, 'normal', 'default');
    }

    public function render_meta_box($post) {
        wp_nonce_field('am_save_meta', 'am_meta_nonce');
        $fields = $this->get_fields($post->ID);
        $latlng_val = '';
        if ($fields['lat'] !== '' && $fields['lng'] !== '') {
            $latlng_val = trim($fields['lat']) . ', ' . trim($fields['lng']);
        }
        ?>
        <style>.am-field{margin:10px 0}.am-field label{display:block;font-weight:600}.am-inline{display:flex;gap:10px}</style>
        <div class="am-field">
            <label for="am_sito"><?php _e('Sito web', 'attivita-mappa'); ?></label>
            <input type="url" id="am_sito" name="am_sito" value="<?php echo esc_attr($fields['sito']); ?>" class="widefat" />
        </div>
        <div class="am-inline">
            <div class="am-field" style="flex:1">
                <label for="am_email"><?php _e('Email', 'attivita-mappa'); ?></label>
                <input type="email" id="am_email" name="am_email" value="<?php echo esc_attr($fields['email']); ?>" class="widefat" />
            </div>
            <div class="am-field" style="flex:1">
                <label for="am_phone"><?php _e('Telefono', 'attivita-mappa'); ?></label>
                <input type="text" id="am_phone" name="am_phone" value="<?php echo esc_attr($fields['phone']); ?>" class="widefat" />
            </div>
        </div>
        <div class="am-field">
            <label for="am_latlng"><?php _e('Coordinate (lat, lng)', 'attivita-mappa'); ?></label>
            <input type="text" id="am_latlng" name="am_latlng" value="<?php echo esc_attr($latlng_val); ?>" class="widefat" placeholder="45.09344761901755, 7.69561707837524" />
            <p class="description"><?php _e('Inserisci le coordinate nel formato restituito da Google Maps: latitudine, longitudine (esempio: 45.09344761901755, 7.69561707837524).', 'attivita-mappa'); ?></p>
        </div>
        <div class="am-field">
            <label for="am_gallery"><?php _e('Galleria immagini', 'attivita-mappa'); ?></label>
            <input type="text" id="am_gallery" name="am_gallery" value="<?php echo esc_attr($fields['gallery']); ?>" class="widefat" placeholder="es. 12,45,83" />
            <p class="description"><?php _e('Suggerimento: usa il pulsante per selezionare immagini dalla libreria. Verranno salvati gli ID media separati da virgola.', 'attivita-mappa'); ?></p>
            <p>
                <button type="button" class="button am-gallery-upload" data-target="#am_gallery"><?php _e('Seleziona immagini', 'attivita-mappa'); ?></button>
                <button type="button" class="button link-delete am-gallery-clear" data-target="#am_gallery"><?php _e('Svuota', 'attivita-mappa'); ?></button>
            </p>
            <div class="am-gallery-preview" data-source-input="#am_gallery"></div>
        </div>
        <div class="am-inline">
            <div class="am-field" style="flex:1">
                <label for="am_facebook"><?php _e('Facebook URL', 'attivita-mappa'); ?></label>
                <input type="url" id="am_facebook" name="am_facebook" value="<?php echo esc_attr($fields['facebook']); ?>" class="widefat" />
            </div>
            <div class="am-field" style="flex:1">
                <label for="am_instagram"><?php _e('Instagram URL', 'attivita-mappa'); ?></label>
                <input type="url" id="am_instagram" name="am_instagram" value="<?php echo esc_attr($fields['instagram']); ?>" class="widefat" />
            </div>
        </div>
        <div class="am-field">
            <label for="am_address"><?php _e('Indirizzo', 'attivita-mappa'); ?></label>
            <input type="text" id="am_address" name="am_address" value="<?php echo esc_attr($fields['address']); ?>" class="widefat" />
        </div>
        <?php
        // Orari settimanali
        $days = [
            'mon' => __('Lunedì', 'attivita-mappa'),
            'tue' => __('Martedì', 'attivita-mappa'),
            'wed' => __('Mercoledì', 'attivita-mappa'),
            'thu' => __('Giovedì', 'attivita-mappa'),
            'fri' => __('Venerdì', 'attivita-mappa'),
            'sat' => __('Sabato', 'attivita-mappa'),
            'sun' => __('Domenica', 'attivita-mappa'),
        ];
        $hours = isset($fields['hours']) && is_array($fields['hours']) ? $fields['hours'] : [];
        // Helper to build options (30-min steps) with specific ranges
        $build_opts = function($startH, $startM, $endH, $endM){
            $opts = '';
            for($h=$startH; $h<=$endH; $h++){
                for($m=0; $m<60; $m+=30){
                    if($h===$startH && $m<$startM) continue;
                    if($h===$endH && $m>$endM) break;
                    if($h===24 && $m>0) break; // no 24:30
                    $val = sprintf('%02d:%02d', $h, $m);
                    $opts .= '<option value="'.esc_attr($val).'">'.esc_html($val).'</option>';
                }
            }
            return $opts;
        };
        $opts_morning_open  = $build_opts(0,0,13,0);   // 00:00–13:00
        $opts_morning_close = $build_opts(8,0,13,0);   // 08:00–13:00
        $opts_after_open    = $build_opts(13,0,18,0);  // 13:00–18:00
        $opts_after_close   = $build_opts(17,0,24,0);  // 17:00–24:00
        ?>
        <div class="am-field">
            <label><?php _e('Orari settimanali', 'attivita-mappa'); ?></label>
            <p class="description"><?php _e('Imposta gli orari per ciascun giorno. Mattina: apertura 00:00–13:00, chiusura 08:00–13:00. Pomeriggio: apertura 13:00–18:00, chiusura 17:00–24:00. Nessun valore predefinito e campi non obbligatori. L’orario continuato usa apertura mattino e chiusura pomeriggio.', 'attivita-mappa'); ?></p>
            <table class="widefat" style="max-width:1000px">
                <thead>
                    <tr>
                        <th><?php _e('Giorno','attivita-mappa'); ?></th>
                        <th><?php _e('Mattina','attivita-mappa'); ?><br/><small><?php _e('Apertura / Chiusura','attivita-mappa'); ?></small></th>
                        <th><?php _e('Pomeriggio','attivita-mappa'); ?><br/><small><?php _e('Apertura / Chiusura','attivita-mappa'); ?></small></th>
                        <th><?php _e('Orario continuato','attivita-mappa'); ?></th>
                        <th><?php _e('Chiuso','attivita-mappa'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach($days as $k=>$label):
                    $row = isset($hours[$k]) && is_array($hours[$k]) ? $hours[$k] : [];
                    // Backward compatibility with legacy keys
                    if(empty($row['morning_open']) && !empty($row['morning_from'])){ $row['morning_open'] = $row['morning_from']; }
                    if(empty($row['morning_close']) && (!empty($row['morning_to']) || !empty($row['morning_from']))){ $row['morning_close'] = isset($row['morning_to']) ? $row['morning_to'] : '13:00'; }
                    if(empty($row['afternoon_open']) && (!empty($row['afternoon_from']) || !empty($row['afternoon_to']))){ $row['afternoon_open'] = isset($row['afternoon_from']) ? $row['afternoon_from'] : '13:00'; }
                    if(empty($row['afternoon_close']) && !empty($row['afternoon_to'])){ $row['afternoon_close'] = $row['afternoon_to']; }
                    $m_open  = isset($row['morning_open']) ? $row['morning_open'] : '';
                    $m_close = isset($row['morning_close']) ? $row['morning_close'] : '';
                    $a_open  = isset($row['afternoon_open']) ? $row['afternoon_open'] : '';
                    $a_close = isset($row['afternoon_close']) ? $row['afternoon_close'] : '';
                    $cont = !empty($row['continuato']);
                    $closed = !empty($row['chiuso']);
                ?>
                    <tr>
                        <td><strong><?php echo esc_html($label); ?></strong></td>
                        <td>
                            <select name="am_hours[<?php echo esc_attr($k); ?>][morning_open]">
                                <option value=""><?php _e('—','attivita-mappa'); ?></option>
                                <?php echo ($m_open!=='') ? str_replace('value="'.esc_attr($m_open).'"', 'value="'.esc_attr($m_open).'" selected', $opts_morning_open) : $opts_morning_open; ?>
                            </select>
                            <select name="am_hours[<?php echo esc_attr($k); ?>][morning_close]">
                                <option value=""><?php _e('—','attivita-mappa'); ?></option>
                                <?php echo ($m_close!=='') ? str_replace('value="'.esc_attr($m_close).'"', 'value="'.esc_attr($m_close).'" selected', $opts_morning_close) : $opts_morning_close; ?>
                            </select>
                        </td>
                        <td>
                            <select name="am_hours[<?php echo esc_attr($k); ?>][afternoon_open]">
                                <option value=""><?php _e('—','attivita-mappa'); ?></option>
                                <?php echo ($a_open!=='') ? str_replace('value="'.esc_attr($a_open).'"', 'value="'.esc_attr($a_open).'" selected', $opts_after_open) : $opts_after_open; ?>
                            </select>
                            <select name="am_hours[<?php echo esc_attr($k); ?>][afternoon_close]">
                                <option value=""><?php _e('—','attivita-mappa'); ?></option>
                                <?php echo ($a_close!=='') ? str_replace('value="'.esc_attr($a_close).'"', 'value="'.esc_attr($a_close).'" selected', $opts_after_close) : $opts_after_close; ?>
                            </select>
                        </td>
                        <td>
                            <label><input type="checkbox" name="am_hours[<?php echo esc_attr($k); ?>][continuato]" value="1" <?php checked($cont); ?>/> <?php _e('Orario continuato','attivita-mappa'); ?></label>
                        </td>
                        <td>
                            <label><input type="checkbox" name="am_hours[<?php echo esc_attr($k); ?>][chiuso]" value="1" <?php checked($closed); ?>/> <?php _e('Chiuso','attivita-mappa'); ?></label>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private function get_fields($post_id) {
        $hours = get_post_meta($post_id, 'am_hours', true);
        if (!is_array($hours)) { $hours = []; }
        return [
            'sito' => get_post_meta($post_id, 'am_sito', true),
            'email' => get_post_meta($post_id, 'am_email', true),
            'phone' => get_post_meta($post_id, 'am_phone', true),
            'address' => get_post_meta($post_id, 'am_address', true),
            'lat' => get_post_meta($post_id, 'am_lat', true),
            'lng' => get_post_meta($post_id, 'am_lng', true),
            'gallery' => get_post_meta($post_id, 'am_gallery', true),
            'facebook' => get_post_meta($post_id, 'am_facebook', true),
            'instagram' => get_post_meta($post_id, 'am_instagram', true),
            'hours' => $hours,
        ];
    }

    public function save_meta_boxes($post_id) {
        if (!isset($_POST['am_meta_nonce']) || !wp_verify_nonce($_POST['am_meta_nonce'], 'am_save_meta')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;

        // Parse combined lat,lng field if provided
        if (isset($_POST['am_latlng'])) {
            $raw = trim(wp_unslash($_POST['am_latlng']));
            // Normalize decimal separator and spaces
            $raw = str_replace([';'], ',', $raw);
            // Extract two numbers (allow negative and decimals)
            if (preg_match('/\s*([+-]?[0-9]*\.?[0-9]+)\s*,\s*([+-]?[0-9]*\.?[0-9]+)\s*/', $raw, $m)){
                $lat = sanitize_text_field($m[1]);
                $lng = sanitize_text_field($m[2]);
                update_post_meta($post_id, 'am_lat', $lat);
                update_post_meta($post_id, 'am_lng', $lng);
            } else {
                // If invalid, clear coordinates to avoid storing bad data
                update_post_meta($post_id, 'am_lat', '');
                update_post_meta($post_id, 'am_lng', '');
            }
        }

        // Save remaining fields
        $fields = [
            'am_sito','am_email','am_phone','am_address','am_gallery','am_facebook','am_instagram',
        ];
        foreach ($fields as $key) {
            if (isset($_POST[$key])) {
                $value = sanitize_text_field($_POST[$key]);
                update_post_meta($post_id, $key, $value);
            } else {
                delete_post_meta($post_id, $key);
            }
        }
        // Save weekly hours
        $days_keys = ['mon','tue','wed','thu','fri','sat','sun'];
        $hours_clean = [];
        if(isset($_POST['am_hours']) && is_array($_POST['am_hours'])){
            foreach($days_keys as $dk){
                $row = isset($_POST['am_hours'][$dk]) && is_array($_POST['am_hours'][$dk]) ? $_POST['am_hours'][$dk] : [];
                $m_open  = isset($row['morning_open']) ? sanitize_text_field($row['morning_open']) : '';
                $m_close = isset($row['morning_close']) ? sanitize_text_field($row['morning_close']) : '';
                $a_open  = isset($row['afternoon_open']) ? sanitize_text_field($row['afternoon_open']) : '';
                $a_close = isset($row['afternoon_close']) ? sanitize_text_field($row['afternoon_close']) : '';
                $continuato = !empty($row['continuato']) ? 1 : 0;
                $chiuso = !empty($row['chiuso']) ? 1 : 0;
                
                $is_hhmm = function($v){ return (bool)preg_match('/^\d{2}:\d{2}$/', (string)$v); };
                // Validate formats and allowed ranges
                if($m_open!=='' && (!$is_hhmm($m_open) || $m_open<'00:00' || $m_open>'13:00')){ $m_open=''; }
                if($m_close!=='' && (!$is_hhmm($m_close) || $m_close<'08:00' || $m_close>'13:00')){ $m_close=''; }
                if($a_open!=='' && (!$is_hhmm($a_open) || $a_open<'13:00' || $a_open>'18:00')){ $a_open=''; }
                if($a_close!=='' && (!$is_hhmm($a_close) || $a_close<'17:00' || $a_close>'24:00')){ $a_close=''; }
                // Enforce closing >= opening when both present
                if($m_open!=='' && $m_close!=='' && $m_close < $m_open){ $m_close = $m_open; }
                if($a_open!=='' && $a_close!=='' && $a_close < $a_open){ $a_close = $a_open; }
                
                $hours_clean[$dk] = [
                    'morning_open' => $m_open,
                    'morning_close' => $m_close,
                    'afternoon_open' => $a_open,
                    'afternoon_close' => $a_close,
                    'continuato' => $continuato,
                    'chiuso' => $chiuso,
                ];
            }
        }
        update_post_meta($post_id, 'am_hours', $hours_clean);
    }

    public function enqueue_assets() {
        $s = $this->get_settings();
        $cluster_enabled = !empty($s['cluster_enabled']);

        wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4');
        if ($cluster_enabled) {
            wp_enqueue_style('leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css', [], '1.5.3');
            wp_enqueue_style('leaflet-markercluster-default', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css', [], '1.5.3');
        }
        $map_css_ver = @filemtime(plugin_dir_path(__FILE__) . 'assets/map.css');
        if(!$map_css_ver){ $map_css_ver = self::VERSION; }
        wp_enqueue_style('am-map-styles', plugin_dir_url(__FILE__) . 'assets/map.css', [], $map_css_ver);

        wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true);
        if ($cluster_enabled) {
            wp_enqueue_script('leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js', ['leaflet'], '1.5.3', true);
            $map_js_ver = @filemtime(plugin_dir_path(__FILE__) . 'assets/map.js');
            if(!$map_js_ver){ $map_js_ver = self::VERSION; }
            wp_enqueue_script('am-map-js', plugin_dir_url(__FILE__) . 'assets/map.js', ['leaflet', 'leaflet-markercluster'], $map_js_ver, true);
        } else {
            $map_js_ver = @filemtime(plugin_dir_path(__FILE__) . 'assets/map.js');
            if(!$map_js_ver){ $map_js_ver = self::VERSION; }
            wp_enqueue_script('am-map-js', plugin_dir_url(__FILE__) . 'assets/map.js', ['leaflet'], $map_js_ver, true);
        }

        // Search assets (autocomplete)
        $search_css_ver = @filemtime(plugin_dir_path(__FILE__) . 'assets/search.css');
        if(!$search_css_ver){ $search_css_ver = self::VERSION; }
        wp_register_style('am-search-style', plugins_url('assets/search.css', __FILE__), [], $search_css_ver);
        $search_js_ver = @filemtime(plugin_dir_path(__FILE__) . 'assets/search.js');
        if(!$search_js_ver){ $search_js_ver = self::VERSION; }
        wp_register_script('am-search', plugins_url('assets/search.js', __FILE__), [], $search_js_ver, true);

        // Language persistence (TranslatePress): enqueue lightweight helper
        $lang_js_ver = @filemtime(plugin_dir_path(__FILE__) . 'assets/lang.js');
        if(!$lang_js_ver){ $lang_js_ver = self::VERSION; }
        wp_enqueue_script('am-lang', plugin_dir_url(__FILE__) . 'assets/lang.js', [], $lang_js_ver, true);
    }

    public function enqueue_admin_assets($hook) {
        $screen = get_current_screen();
        // Post editor assets
        if ('post.php' == $hook || 'post-new.php' == $hook) {
            if (is_object($screen) && $screen->post_type == self::POST_TYPE) {
                wp_enqueue_style('wp-color-picker');
                if(function_exists('wp_enqueue_media')){ wp_enqueue_media(); }
                $admin_css_ver = @filemtime(plugin_dir_path(__FILE__) . 'assets/admin.css');
                if(!$admin_css_ver){ $admin_css_ver = self::VERSION; }
                wp_enqueue_style('am-admin-styles', plugin_dir_url(__FILE__) . 'assets/admin.css', [], $admin_css_ver);
                $admin_js_ver = @filemtime(plugin_dir_path(__FILE__) . 'assets/admin.js');
                if(!$admin_js_ver){ $admin_js_ver = self::VERSION; }
                wp_enqueue_script('am-admin-js', plugin_dir_url(__FILE__) . 'assets/admin.js', ['wp-color-picker', 'jquery'], $admin_js_ver, true);
                wp_localize_script('am-admin-js', 'AM_ADMIN_DATA', [
                    'ajax_url' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('am_admin_nonce'),
                ]);
            }
        }
        // Taxonomy screen: enable media uploader for marker icon field
        if (is_object($screen) && $screen->id === 'edit-' . self::TAXONOMY) {
            wp_enqueue_media();
            // Reuse admin.js to attach uploader handlers
            $admin_js_ver2 = @filemtime(plugin_dir_path(__FILE__) . 'assets/admin.js');
            if(!$admin_js_ver2){ $admin_js_ver2 = self::VERSION; }
            wp_enqueue_script('am-admin-js', plugin_dir_url(__FILE__) . 'assets/admin.js', ['jquery'], $admin_js_ver2, true);
        }
    }

    private function get_settings(){
        $opt = get_option('am_settings', []);
        $defaults = [
            // Map padding (desktop px)
            'map_pad_top' => 0,
            'map_pad_right' => 0,
            'map_pad_bottom' => 0,
            'map_pad_left' => 0,
            // Map padding mobile (px)
            'map_pad_m_top' => 0,
            'map_pad_m_right' => 0,
            'map_pad_m_bottom' => 0,
            'map_pad_m_left' => 0,
            // Sticky header (Elementor)
            'enable_header' => 0,
            'header_template_id' => '',
            'header_vh' => 15,
            // Sticky footer (Elementor)
            'enable_footer' => 0,
            'footer_template_id' => '',
            'footer_height' => '80px',
            'cat_dd_class' => '',
            'cat_dd_width' => '',
            'cat_dd_show_all' => 1,
            'cat_dd_all_label' => __('Tutte le categorie', 'attivita-mappa'),
            // Stile popup globale
            'popup_google_font_url' => '',
            'popup_bg_color' => '',
            'popup_text_color' => '',
            'popup_title_font_size' => '',
            'popup_excerpt_font_size' => '',
            'popup_button_bg_color' => '',
            'popup_button_text_color' => '',
            'popup_button_hover_bg_color' => '',
            'popup_button_hover_text_color' => '',
            // Template popup desktop
            'desktop_popup_template_id' => '',
            // Hours behavior
            'hours_undefined_as_open' => 0,
            // Clustering (MarkerCluster)
            'cluster_enabled' => 0,
            'cluster_disable_at_zoom' => '', // empty = default
            'cluster_max_radius' => '', // empty = default
            'cluster_spiderfy_on_max' => 1,
            'cluster_show_coverage' => 0,
            'cluster_zoom_to_bounds' => 1,
            // Mobile modal settings
            'mobile_modal_header_height' => 100,
            'mobile_modal_header_vh' => 30,
            'mobile_modal_show_more' => 1,
            // Mobile modal size (small dialog)
            'mobile_modal_width' => 360,
            'mobile_modal_height' => 520,
                        // Mobile modal directions button
                        'mobile_modal_show_directions' => 1,
                        'mobile_modal_directions_label' => __('Indicazioni', 'attivita-mappa'),
                        'mobile_modal_directions_icon' => '↪',
                        // Icone per link dei contatti/social mostrati dagli shortcode
                        'social_facebook_icon_url' => '',
                        'social_facebook_icon_size' => 18,
                        'social_instagram_icon_url' => '',
                        'social_instagram_icon_size' => 18,
                        'social_website_icon_url' => '',
                        'social_website_icon_size' => 18,
                        'social_email_icon_url' => '',
                        'social_email_icon_size' => 18,
                        'social_phone_icon_url' => '',
                        'social_phone_icon_size' => 18,
                        // Mobile layout heights (vh) for map and search footer
                        'mobile_map_vh' => 70,
                        'mobile_search_vh' => 30,
                        // Mobile search compactness
                        'mobile_search_compact_scale' => 100,
                                    // Gallery
                                    'gallery_image_size' => 'large',
        ];
        $settings = wp_parse_args($opt, $defaults);
        // Register dynamic label with TranslatePress so it can be translated
        if (function_exists('do_action') && isset($settings['cat_dd_all_label'])) {
            do_action('trp_register_string', (string) $settings['cat_dd_all_label'], 'attivita-mappa', 'cat_dropdown_all_label', false);
        }
        return $settings;
    }

    public function register_admin_pages(){
        add_submenu_page(
            'edit.php?post_type=' . self::POST_TYPE,
            __('Impostazioni', 'attivita-mappa'),
            __('Impostazioni', 'attivita-mappa'),
            'manage_options',
            'am-settings',
            [$this, 'render_settings_page']
        );
    }

    public function render_settings_page(){
        if (!current_user_can('manage_options')) return;
        // Ensure media uploader available for image field and our admin script for upload button
        if(function_exists('wp_enqueue_media')){ wp_enqueue_media(); }
        $admin_js_ver3 = @filemtime(plugin_dir_path(__FILE__) . 'assets/admin.js');
        if(!$admin_js_ver3){ $admin_js_ver3 = self::VERSION; }
        wp_enqueue_script('am-admin-js', plugin_dir_url(__FILE__) . 'assets/admin.js', ['jquery'], $admin_js_ver3, true);
        $saved = false;
        if (isset($_POST['am_settings_nonce']) && wp_verify_nonce($_POST['am_settings_nonce'], 'am_save_settings')){
            $opt = [
                // Sticky header
                'enable_header' => isset($_POST['am_enable_header']) ? 1 : 0,
                'header_template_id' => isset($_POST['am_header_template_id']) ? intval($_POST['am_header_template_id']) : '',
                'header_vh' => (function(){ $v = isset($_POST['am_header_vh']) ? intval($_POST['am_header_vh']) : 15; if($v < 5) $v = 5; if($v > 50) $v = 50; return $v; })(),
                // Sticky footer
                'enable_footer' => isset($_POST['am_enable_footer']) ? 1 : 0,
                'footer_template_id' => isset($_POST['am_footer_template_id']) ? intval($_POST['am_footer_template_id']) : '',
                'footer_height' => isset($_POST['am_footer_height']) ? sanitize_text_field($_POST['am_footer_height']) : '80px',
                'cat_dd_class' => isset($_POST['am_cat_dd_class']) ? sanitize_text_field($_POST['am_cat_dd_class']) : '',
                'cat_dd_width' => isset($_POST['am_cat_dd_width']) ? sanitize_text_field($_POST['am_cat_dd_width']) : '',
                'cat_dd_show_all' => isset($_POST['am_cat_dd_show_all']) ? 1 : 0,
                'cat_dd_all_label' => isset($_POST['am_cat_dd_all_label']) ? sanitize_text_field($_POST['am_cat_dd_all_label']) : __('Tutte le categorie', 'attivita-mappa'),
                // Stile popup globale
                'popup_google_font_url' => isset($_POST['am_popup_google_font_url']) ? esc_url_raw($_POST['am_popup_google_font_url']) : '',
                'popup_bg_color' => isset($_POST['am_popup_bg_color']) ? sanitize_text_field($_POST['am_popup_bg_color']) : '',
                'popup_text_color' => isset($_POST['am_popup_text_color']) ? sanitize_text_field($_POST['am_popup_text_color']) : '',
                'popup_title_font_size' => isset($_POST['am_popup_title_font_size']) ? sanitize_text_field($_POST['am_popup_title_font_size']) : '',
                'popup_excerpt_font_size' => isset($_POST['am_popup_excerpt_font_size']) ? sanitize_text_field($_POST['am_popup_excerpt_font_size']) : '',
                'popup_button_bg_color' => isset($_POST['am_popup_button_bg_color']) ? sanitize_text_field($_POST['am_popup_button_bg_color']) : '',
                'popup_button_text_color' => isset($_POST['am_popup_button_text_color']) ? sanitize_text_field($_POST['am_popup_button_text_color']) : '',
                'popup_button_hover_bg_color' => isset($_POST['am_popup_button_hover_bg_color']) ? sanitize_text_field($_POST['am_popup_button_hover_bg_color']) : '',
                'popup_button_hover_text_color' => isset($_POST['am_popup_button_hover_text_color']) ? sanitize_text_field($_POST['am_popup_button_hover_text_color']) : '',
                // Template popup desktop
                'desktop_popup_template_id' => isset($_POST['am_desktop_popup_template_id']) ? intval($_POST['am_desktop_popup_template_id']) : '',
                // Hours behavior
                'hours_undefined_as_open' => isset($_POST['am_hours_undefined_as_open']) ? 1 : 0,
                // Clustering
                'cluster_enabled' => isset($_POST['am_cluster_enabled']) ? 1 : 0,
                'cluster_disable_at_zoom' => isset($_POST['am_cluster_disable_at_zoom']) ? sanitize_text_field($_POST['am_cluster_disable_at_zoom']) : '',
                'cluster_max_radius' => isset($_POST['am_cluster_max_radius']) ? sanitize_text_field($_POST['am_cluster_max_radius']) : '',
                'cluster_spiderfy_on_max' => isset($_POST['am_cluster_spiderfy_on_max']) ? 1 : 0,
                'cluster_show_coverage' => isset($_POST['am_cluster_show_coverage']) ? 1 : 0,
                'cluster_zoom_to_bounds' => isset($_POST['am_cluster_zoom_to_bounds']) ? 1 : 0,
                                // Mobile modal
                                'mobile_modal_header_height' => (function(){ $v = isset($_POST['am_mobile_modal_header_height']) ? intval($_POST['am_mobile_modal_header_height']) : 100; if($v < 50) $v = 50; if($v > 100) $v = 100; return $v; })(),
                                'mobile_modal_header_vh' => (function(){ $v = isset($_POST['am_mobile_modal_header_vh']) ? intval($_POST['am_mobile_modal_header_vh']) : 30; if($v < 20) $v = 20; if($v > 50) $v = 50; return $v; })(),
                                'mobile_modal_show_more' => isset($_POST['am_mobile_modal_show_more']) ? 1 : 0,
                                                // Mobile modal size
                                                'mobile_modal_width' => (function(){ $v = isset($_POST['am_mobile_modal_width']) ? intval($_POST['am_mobile_modal_width']) : 360; if($v < 240) $v = 240; if($v > 800) $v = 800; return $v; })(),
                                                'mobile_modal_height' => (function(){ $v = isset($_POST['am_mobile_modal_height']) ? intval($_POST['am_mobile_modal_height']) : 520; if($v < 240) $v = 240; if($v > 1000) $v = 1000; return $v; })(),
                                                                                // Directions button
                                                                                'mobile_modal_show_directions' => isset($_POST['am_mobile_modal_show_directions']) ? 1 : 0,
                                                                                'mobile_modal_directions_label' => isset($_POST['am_mobile_modal_directions_label']) ? sanitize_text_field($_POST['am_mobile_modal_directions_label']) : __('Indicazioni','attivita-mappa'),
                                                                                'mobile_modal_directions_icon' => isset($_POST['am_mobile_modal_directions_icon']) ? wp_kses_post($_POST['am_mobile_modal_directions_icon']) : '↪',
                                                                                // Icone per contatti/social usate dagli shortcode
                                                                                'social_facebook_icon_url' => isset($_POST['am_social_facebook_icon_url']) ? esc_url_raw($_POST['am_social_facebook_icon_url']) : '',
                                                                                'social_facebook_icon_size' => (function(){ $v = isset($_POST['am_social_facebook_icon_size']) ? intval($_POST['am_social_facebook_icon_size']) : 18; if($v < 10) $v = 10; if($v > 96) $v = 96; return $v; })(),
                                                                                'social_instagram_icon_url' => isset($_POST['am_social_instagram_icon_url']) ? esc_url_raw($_POST['am_social_instagram_icon_url']) : '',
                                                                                'social_instagram_icon_size' => (function(){ $v = isset($_POST['am_social_instagram_icon_size']) ? intval($_POST['am_social_instagram_icon_size']) : 18; if($v < 10) $v = 10; if($v > 96) $v = 96; return $v; })(),
                                                                                'social_website_icon_url' => isset($_POST['am_social_website_icon_url']) ? esc_url_raw($_POST['am_social_website_icon_url']) : '',
                                                                                'social_website_icon_size' => (function(){ $v = isset($_POST['am_social_website_icon_size']) ? intval($_POST['am_social_website_icon_size']) : 18; if($v < 10) $v = 10; if($v > 96) $v = 96; return $v; })(),
                                                                                'social_email_icon_url' => isset($_POST['am_social_email_icon_url']) ? esc_url_raw($_POST['am_social_email_icon_url']) : '',
                                                                                'social_email_icon_size' => (function(){ $v = isset($_POST['am_social_email_icon_size']) ? intval($_POST['am_social_email_icon_size']) : 18; if($v < 10) $v = 10; if($v > 96) $v = 96; return $v; })(),
                                                                                'social_phone_icon_url' => isset($_POST['am_social_phone_icon_url']) ? esc_url_raw($_POST['am_social_phone_icon_url']) : '',
                                                                                'social_phone_icon_size' => (function(){ $v = isset($_POST['am_social_phone_icon_size']) ? intval($_POST['am_social_phone_icon_size']) : 18; if($v < 10) $v = 10; if($v > 96) $v = 96; return $v; })(),
                                                                                // Mobile layout heights (vh)
                                                                                'mobile_map_vh' => (function(){ $v = isset($_POST['am_mobile_map_vh']) ? intval($_POST['am_mobile_map_vh']) : 70; if($v < 40) $v = 40; if($v > 100) $v = 100; return $v; })(),
                                                                                'mobile_search_vh' => (function(){ $v = isset($_POST['am_mobile_search_vh']) ? intval($_POST['am_mobile_search_vh']) : 30; if($v < 10) $v = 10; if($v > 60) $v = 60; return $v; })(),
                                                                                // Mobile search compactness scale (%) 60–100
                                                                                'mobile_search_compact_scale' => (function(){ $v = isset($_POST['am_mobile_search_compact_scale']) ? intval($_POST['am_mobile_search_compact_scale']) : 100; if($v < 60) $v = 60; if($v > 100) $v = 100; return $v; })(),
                                                                                // Gallery defaults
                                                                                'gallery_image_size' => (function(){ $v = isset($_POST['am_gallery_image_size']) ? sanitize_key($_POST['am_gallery_image_size']) : 'large'; return $v; })(),
                                                                                                // Map padding (desktop/mobile px)
                                                                                                'map_pad_top' => (isset($_POST['am_map_pad_top']) ? max(0, intval($_POST['am_map_pad_top'])) : 0),
                                                                                                'map_pad_right' => (isset($_POST['am_map_pad_right']) ? max(0, intval($_POST['am_map_pad_right'])) : 0),
                                                                                                'map_pad_bottom' => (isset($_POST['am_map_pad_bottom']) ? max(0, intval($_POST['am_map_pad_bottom'])) : 0),
                                                                                                'map_pad_left' => (isset($_POST['am_map_pad_left']) ? max(0, intval($_POST['am_map_pad_left'])) : 0),
                                                                                                'map_pad_m_top' => (isset($_POST['am_map_pad_m_top']) ? max(0, intval($_POST['am_map_pad_m_top'])) : 0),
                                                                                                'map_pad_m_right' => (isset($_POST['am_map_pad_m_right']) ? max(0, intval($_POST['am_map_pad_m_right'])) : 0),
                                                                                                'map_pad_m_bottom' => (isset($_POST['am_map_pad_m_bottom']) ? max(0, intval($_POST['am_map_pad_m_bottom'])) : 0),
                                                                                                'map_pad_m_left' => (isset($_POST['am_map_pad_m_left']) ? max(0, intval($_POST['am_map_pad_m_left'])) : 0),
            ];
            // Register the dynamic "All" label with TranslatePress for translation
            if (function_exists('do_action') && isset($opt['cat_dd_all_label'])) {
                do_action('trp_register_string', (string) $opt['cat_dd_all_label'], 'attivita-mappa', 'cat_dropdown_all_label', false);
            }
            update_option('am_settings', $opt);
            $saved = true;
        }
        $s = $this->get_settings();
        ?>
        <div class="wrap">
          <h1><?php esc_html_e('Impostazioni Attività Mappa', 'attivita-mappa'); ?></h1>
          <?php if($saved): ?><div class="updated notice"><p><?php esc_html_e('Impostazioni salvate.', 'attivita-mappa'); ?></p></div><?php endif; ?>
          <form method="post">
            <?php wp_nonce_field('am_save_settings', 'am_settings_nonce'); ?>
            <h2><?php esc_html_e('Header sticky (Elementor)', 'attivita-mappa'); ?></h2>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Abilita header sticky', 'attivita-mappa'); ?></th>
                <td><label><input type="checkbox" name="am_enable_header" value="1" <?php checked($s['enable_header'], 1); ?>/> <?php esc_html_e('Abilita', 'attivita-mappa'); ?></label></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('ID Template Elementor (header)', 'attivita-mappa'); ?></th>
                <td><input type="number" name="am_header_template_id" value="<?php echo esc_attr($s['header_template_id']); ?>" class="regular-text" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Altezza header su mobile (vh)', 'attivita-mappa'); ?></th>
                <td><input type="number" name="am_header_vh" value="<?php echo isset($s['header_vh']) ? intval($s['header_vh']) : 15; ?>" class="small-text" min="5" max="50" step="1" /></td>
              </tr>
            </table>

            <h2><?php esc_html_e('Footer sticky (Elementor)', 'attivita-mappa'); ?></h2>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Abilita footer sticky', 'attivita-mappa'); ?></th>
                <td><label><input type="checkbox" name="am_enable_footer" value="1" <?php checked($s['enable_footer'], 1); ?>/> <?php esc_html_e('Abilita', 'attivita-mappa'); ?></label></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('ID Template Elementor', 'attivita-mappa'); ?></th>
                <td><input type="number" name="am_footer_template_id" value="<?php echo esc_attr($s['footer_template_id']); ?>" class="regular-text" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Altezza footer (CSS)', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_footer_height" value="<?php echo esc_attr($s['footer_height']); ?>" class="regular-text" placeholder="80px" /></td>
              </tr>
            </table>

            <h2><?php esc_html_e('Mobile: dimensioni mappa e footer ricerca', 'attivita-mappa'); ?></h2>
            <p class="description"><?php esc_html_e('Imposta le altezze in viewport height (vh) per dispositivi mobili. La mappa userà la prima altezza, i campi di ricerca in basso useranno la seconda.', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Altezza mappa (vh) su mobile', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" name="am_mobile_map_vh" value="<?php echo isset($s['mobile_map_vh']) ? intval($s['mobile_map_vh']) : 70; ?>" class="small-text" min="40" max="100" step="1" />
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Altezza campi ricerca (vh) su mobile', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" name="am_mobile_search_vh" value="<?php echo isset($s['mobile_search_vh']) ? intval($s['mobile_search_vh']) : 30; ?>" class="small-text" min="10" max="60" step="1" />
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Compattezza campi ricerca su mobile (%)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" name="am_mobile_search_compact_scale" value="<?php echo isset($s['mobile_search_compact_scale']) ? intval($s['mobile_search_compact_scale']) : 100; ?>" class="small-text" min="60" max="100" step="5" />
                  <p class="description"><?php esc_html_e('Riduce proporzionalmente dimensioni e spazi del form nel footer su mobile. 100% = dimensione normale.', 'attivita-mappa'); ?></p>
                </td>
              </tr>
            </table>

            <h2><?php esc_html_e('Padding mappa (desktop e mobile)', 'attivita-mappa'); ?></h2>
            <p class="description"><?php esc_html_e('Imposta un padding interno al contenitore della mappa, diverso per desktop e mobile. Valori in pixel.', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Desktop (px)', 'attivita-mappa'); ?></th>
                <td>
                  <label><?php esc_html_e('Alto', 'attivita-mappa'); ?> <input type="number" name="am_map_pad_top" value="<?php echo esc_attr(intval($s['map_pad_top'])); ?>" class="small-text" min="0" step="1" /></label>
                  &nbsp;
                  <label><?php esc_html_e('Destro', 'attivita-mappa'); ?> <input type="number" name="am_map_pad_right" value="<?php echo esc_attr(intval($s['map_pad_right'])); ?>" class="small-text" min="0" step="1" /></label>
                  &nbsp;
                  <label><?php esc_html_e('Basso', 'attivita-mappa'); ?> <input type="number" name="am_map_pad_bottom" value="<?php echo esc_attr(intval($s['map_pad_bottom'])); ?>" class="small-text" min="0" step="1" /></label>
                  &nbsp;
                  <label><?php esc_html_e('Sinistro', 'attivita-mappa'); ?> <input type="number" name="am_map_pad_left" value="<?php echo esc_attr(intval($s['map_pad_left'])); ?>" class="small-text" min="0" step="1" /></label>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Mobile (px)', 'attivita-mappa'); ?></th>
                <td>
                  <label><?php esc_html_e('Alto', 'attivita-mappa'); ?> <input type="number" name="am_map_pad_m_top" value="<?php echo esc_attr(intval($s['map_pad_m_top'])); ?>" class="small-text" min="0" step="1" /></label>
                  &nbsp;
                  <label><?php esc_html_e('Destro', 'attivita-mappa'); ?> <input type="number" name="am_map_pad_m_right" value="<?php echo esc_attr(intval($s['map_pad_m_right'])); ?>" class="small-text" min="0" step="1" /></label>
                  &nbsp;
                  <label><?php esc_html_e('Basso', 'attivita-mappa'); ?> <input type="number" name="am_map_pad_m_bottom" value="<?php echo esc_attr(intval($s['map_pad_m_bottom'])); ?>" class="small-text" min="0" step="1" /></label>
                  &nbsp;
                  <label><?php esc_html_e('Sinistro', 'attivita-mappa'); ?> <input type="number" name="am_map_pad_m_left" value="<?php echo esc_attr(intval($s['map_pad_m_left'])); ?>" class="small-text" min="0" step="1" /></label>
                </td>
              </tr>
            </table>

            <h2><?php esc_html_e('Shortcode: Tendina Categorie', 'attivita-mappa'); ?></h2>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Classe CSS', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_cat_dd_class" value="<?php echo esc_attr($s['cat_dd_class']); ?>" class="regular-text" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Larghezza (CSS)', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_cat_dd_width" value="<?php echo esc_attr($s['cat_dd_width']); ?>" class="regular-text" placeholder="240px" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Mostra opzione "Tutte"', 'attivita-mappa'); ?></th>
                <td><label><input type="checkbox" name="am_cat_dd_show_all" value="1" <?php checked($s['cat_dd_show_all'], 1); ?>/> <?php esc_html_e('Sì', 'attivita-mappa'); ?></label></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Etichetta opzione "Tutte"', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_cat_dd_all_label" value="<?php echo esc_attr($s['cat_dd_all_label']); ?>" class="regular-text" /></td>
              </tr>
            </table>

            <h2><?php esc_html_e('Orari: comportamento predefinito', 'attivita-mappa'); ?></h2>
            <p class="description"><?php esc_html_e('Decidi come considerare le attività che non hanno orari definiti per il giorno corrente (usato nel filtro/indicatore "aperto ora").', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Attività senza orari definiti', 'attivita-mappa'); ?></th>
                <td>
                  <label>
                    <input type="checkbox" name="am_hours_undefined_as_open" value="1" <?php checked(!empty($s['hours_undefined_as_open']), 1); ?>/>
                    <?php esc_html_e('Trattale come APERTE', 'attivita-mappa'); ?>
                  </label>
                  <p class="description"><?php esc_html_e('Se disattivato, verranno considerate CHIUSE (default). Questa impostazione influisce solo sulla logica "aperto ora" della mappa.', 'attivita-mappa'); ?></p>
                </td>
              </tr>
            </table>

            <h2><?php esc_html_e('Clustering marker (MarkerCluster)', 'attivita-mappa'); ?></h2>
            <p class="description"><?php esc_html_e('Puoi disattivare i cluster o regolare i parametri di MarkerCluster. Per ora, i cluster sono disattivati per impostazione predefinita.', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Abilita clustering', 'attivita-mappa'); ?></th>
                <td><label><input type="checkbox" name="am_cluster_enabled" value="1" <?php checked($s['cluster_enabled'], 1); ?>/> <?php esc_html_e('Sì (usa MarkerCluster)', 'attivita-mappa'); ?></label></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Disabilita cluster a zoom', 'attivita-mappa'); ?></th>
                <td><input type="number" name="am_cluster_disable_at_zoom" value="<?php echo esc_attr($s['cluster_disable_at_zoom']); ?>" class="small-text" min="0" max="22" step="1" /> <span class="description"><?php esc_html_e('Lascia vuoto per default', 'attivita-mappa'); ?></span></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Raggio massimo cluster (px)', 'attivita-mappa'); ?></th>
                <td><input type="number" name="am_cluster_max_radius" value="<?php echo esc_attr($s['cluster_max_radius']); ?>" class="small-text" min="1" max="200" step="1" /> <span class="description"><?php esc_html_e('Lascia vuoto per default', 'attivita-mappa'); ?></span></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Spiderfy allo zoom massimo', 'attivita-mappa'); ?></th>
                <td><label><input type="checkbox" name="am_cluster_spiderfy_on_max" value="1" <?php checked($s['cluster_spiderfy_on_max'], 1); ?>/> <?php esc_html_e('Sì', 'attivita-mappa'); ?></label></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Mostra copertura al passaggio', 'attivita-mappa'); ?></th>
                <td><label><input type="checkbox" name="am_cluster_show_coverage" value="1" <?php checked($s['cluster_show_coverage'], 1); ?>/> <?php esc_html_e('Sì', 'attivita-mappa'); ?></label></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Zoom ai bounds al click', 'attivita-mappa'); ?></th>
                <td><label><input type="checkbox" name="am_cluster_zoom_to_bounds" value="1" <?php checked($s['cluster_zoom_to_bounds'], 1); ?>/> <?php esc_html_e('Sì', 'attivita-mappa'); ?></label></td>
              </tr>
            </table>

            <h2><?php esc_html_e('Modale mobile (solo su schermi piccoli)', 'attivita-mappa'); ?></h2>
            <p class="description"><?php esc_html_e('Quando l\'utente tocca un marker da mobile, si apre un modale a tutto schermo. Qui puoi impostare dimensioni e pulsanti della modale.', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Altezza immagine (vh)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" id="am_mobile_modal_header_vh" name="am_mobile_modal_header_vh" value="<?php echo esc_attr( max(20, min(50, intval(isset($s['mobile_modal_header_vh']) ? $s['mobile_modal_header_vh'] : 30)))); ?>" class="small-text" min="20" max="50" step="1" />
                  <span class="description"><?php esc_html_e('Valori consentiti: 20–50 vh', 'attivita-mappa'); ?></span>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Dimensioni popup (mobile)', 'attivita-mappa'); ?></th>
                <td>
                  <label><?php esc_html_e('Larghezza (px):', 'attivita-mappa'); ?> <input type="number" id="am_mobile_modal_width" name="am_mobile_modal_width" value="<?php echo esc_attr( intval($s['mobile_modal_width']) ); ?>" class="small-text" min="240" max="800" step="10" /></label>
                  &nbsp;&nbsp;
                  <label><?php esc_html_e('Altezza (px):', 'attivita-mappa'); ?> <input type="number" id="am_mobile_modal_height" name="am_mobile_modal_height" value="<?php echo esc_attr( intval($s['mobile_modal_height']) ); ?>" class="small-text" min="240" max="1000" step="10" /></label>
                  <p class="description"><?php esc_html_e('Dimensioni del popup modale che appare sopra la mappa su dispositivi mobili.', 'attivita-mappa'); ?></p>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Mostra pulsante "Scopri di più" su mobile', 'attivita-mappa'); ?></th>
                <td>
                  <label><input type="checkbox" name="am_mobile_modal_show_more" value="1" <?php checked(!empty($s['mobile_modal_show_more']), 1); ?>/> <?php esc_html_e('Sì, mostra il pulsante', 'attivita-mappa'); ?></label>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Mostra pulsante Indicazioni', 'attivita-mappa'); ?></th>
                <td>
                  <label><input type="checkbox" name="am_mobile_modal_show_directions" value="1" <?php checked(!empty($s['mobile_modal_show_directions']), 1); ?>/>
                  <?php esc_html_e('Sì, mostra il pulsante con link alle indicazioni (Google Maps)', 'attivita-mappa'); ?></label>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Etichetta pulsante Indicazioni', 'attivita-mappa'); ?></th>
                <td>
                  <input type="text" name="am_mobile_modal_directions_label" value="<?php echo esc_attr($s['mobile_modal_directions_label']); ?>" class="regular-text" placeholder="<?php esc_attr_e('Indicazioni','attivita-mappa'); ?>" />
                  <p class="description"><?php esc_html_e('Testo del pulsante nella modale mobile. È traducibile con TranslatePress.', 'attivita-mappa'); ?></p>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Icona pulsante Indicazioni (HTML)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="text" name="am_mobile_modal_directions_icon" value="<?php echo esc_attr($s['mobile_modal_directions_icon']); ?>" class="regular-text" placeholder="↪" />
                  <p class="description"><?php esc_html_e('HTML semplice per l\'icona (es. ↪ oppure <i class=\'fa fa-location-arrow\'></i>).', 'attivita-mappa'); ?></p>
                </td>
              </tr>
            </table>

            <h2><?php esc_html_e('Shortcode: icone per link contatti/social', 'attivita-mappa'); ?></h2>
            <p class="description"><?php esc_html_e('Scegli un\'immagine icona e la dimensione per ciascun tipo di link. Gli shortcode produrranno un\'icona cliccabile che apre il relativo link.', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Facebook: immagine icona', 'attivita-mappa'); ?></th>
                <td>
                  <input type="url" id="am_social_facebook_icon_url" name="am_social_facebook_icon_url" value="<?php echo esc_attr($s['social_facebook_icon_url']); ?>" class="regular-text" placeholder="https://..." />
                  <button type="button" class="button am-image-upload" data-target="#am_social_facebook_icon_url"><?php esc_html_e('Scegli immagine', 'attivita-mappa'); ?></button>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Facebook: dimensione (px)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" name="am_social_facebook_icon_size" value="<?php echo esc_attr(intval($s['social_facebook_icon_size'])); ?>" class="small-text" min="10" max="96" step="1" />
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Instagram: immagine icona', 'attivita-mappa'); ?></th>
                <td>
                  <input type="url" id="am_social_instagram_icon_url" name="am_social_instagram_icon_url" value="<?php echo esc_attr($s['social_instagram_icon_url']); ?>" class="regular-text" placeholder="https://..." />
                  <button type="button" class="button am-image-upload" data-target="#am_social_instagram_icon_url"><?php esc_html_e('Scegli immagine', 'attivita-mappa'); ?></button>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Instagram: dimensione (px)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" name="am_social_instagram_icon_size" value="<?php echo esc_attr(intval($s['social_instagram_icon_size'])); ?>" class="small-text" min="10" max="96" step="1" />
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Website: immagine icona', 'attivita-mappa'); ?></th>
                <td>
                  <input type="url" id="am_social_website_icon_url" name="am_social_website_icon_url" value="<?php echo esc_attr($s['social_website_icon_url']); ?>" class="regular-text" placeholder="https://..." />
                  <button type="button" class="button am-image-upload" data-target="#am_social_website_icon_url"><?php esc_html_e('Scegli immagine', 'attivita-mappa'); ?></button>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Website: dimensione (px)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" name="am_social_website_icon_size" value="<?php echo esc_attr(intval($s['social_website_icon_size'])); ?>" class="small-text" min="10" max="96" step="1" />
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Email: immagine icona', 'attivita-mappa'); ?></th>
                <td>
                  <input type="url" id="am_social_email_icon_url" name="am_social_email_icon_url" value="<?php echo esc_attr($s['social_email_icon_url']); ?>" class="regular-text" placeholder="https://..." />
                  <button type="button" class="button am-image-upload" data-target="#am_social_email_icon_url"><?php esc_html_e('Scegli immagine', 'attivita-mappa'); ?></button>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Email: dimensione (px)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" name="am_social_email_icon_size" value="<?php echo esc_attr(intval($s['social_email_icon_size'])); ?>" class="small-text" min="10" max="96" step="1" />
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Telefono: immagine icona', 'attivita-mappa'); ?></th>
                <td>
                  <input type="url" id="am_social_phone_icon_url" name="am_social_phone_icon_url" value="<?php echo esc_attr($s['social_phone_icon_url']); ?>" class="regular-text" placeholder="https://..." />
                  <button type="button" class="button am-image-upload" data-target="#am_social_phone_icon_url"><?php esc_html_e('Scegli immagine', 'attivita-mappa'); ?></button>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Telefono: dimensione (px)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" name="am_social_phone_icon_size" value="<?php echo esc_attr(intval($s['social_phone_icon_size'])); ?>" class="small-text" min="10" max="96" step="1" />
                </td>
              </tr>
            </table>

            <h2><?php esc_html_e('Galleria', 'attivita-mappa'); ?></h2>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Dimensione immagini predefinita', 'attivita-mappa'); ?></th>
                <td>
                  <?php $sizes = function_exists('get_intermediate_image_sizes') ? get_intermediate_image_sizes() : []; $sizes = is_array($sizes)? $sizes: []; $sizes = array_values(array_unique(array_merge(['thumbnail','medium','large','full'], $sizes))); ?>
                  <select name="am_gallery_image_size">
                    <?php foreach($sizes as $size): ?>
                      <option value="<?php echo esc_attr($size); ?>" <?php selected(isset($s['gallery_image_size'])?$s['gallery_image_size']:'large', $size); ?>><?php echo esc_html($size); ?></option>
                    <?php endforeach; ?>
                  </select>
                  <p class="description"><?php esc_html_e('Seleziona la misura di immagine di WordPress da usare nello shortcode [attivita_gallery] (puoi sempre sovrascriverla con l’attributo size="").', 'attivita-mappa'); ?></p>
                </td>
              </tr>
            </table>

            <h2><?php esc_html_e('Template Elementor: riferimenti campi', 'attivita-mappa'); ?></h2>
            <p class="description"><?php esc_html_e('Usa questi shortcode nel widget "Shortcode" di Elementor dentro il template delle Attività (CPT attivita). Funzionano anche nelle pagine normali passando l\'ID con l\'attributo id="".', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('Shortcode generico', 'attivita-mappa'); ?></th>
                <td>
                  <code>[attivita_field key="address"]</code><br/>
                  <code>[attivita_field key="website" format="link"]</code><br/>
                  <code>[attivita_field key="email" format="mailto"]</code><br/>
                  <code>[attivita_field key="phone" format="tel"]</code><br/>
                  <code>[attivita_field key="categories" sep=", "]</code><br/>
                  <small><?php esc_html_e('Opzioni: id, format (plain|link|mailto|tel), before, after, before_class, after_class, sep (per categorie). Nota: il campo non viene mostrato se vuoto; before/after sono traducibili con TranslatePress.', 'attivita-mappa'); ?></small>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Alias rapidi', 'attivita-mappa'); ?></th>
                <td>
                  <code>[attivita_address]</code>
                  <code>[attivita_website]</code>
                  <code>[attivita_email]</code>
                  <code>[attivita_phone]</code>
                  <code>[attivita_instagram]</code>
                  <code>[attivita_facebook]</code>
                  <code>[attivita_categories]</code>
                  <code>[attivita_permalink]</code>
                  <code>[attivita_title]</code>
                  <code>[attivita_excerpt]</code>
                  <code>[attivita_directions]</code>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Chiavi supportate (key="...")', 'attivita-mappa'); ?></th>
                <td>
                  <code>title</code>, <code>excerpt</code>, <code>content</code>, <code>permalink</code>, <code>address</code>, <code>website</code>/<code>sito</code>, <code>email</code>, <code>phone</code>, <code>facebook</code>, <code>instagram</code>, <code>categories</code>.<br/>
                  <small><?php esc_html_e('Puoi anche leggere direttamente una meta chiave con prefisso am_, ad es. key="am_address".', 'attivita-mappa'); ?></small>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Esempi con ID', 'attivita-mappa'); ?></th>
                <td>
                  <code>[attivita_field key="address" id="123"]</code><br/>
                  <code>[attivita_website id="123"]</code>
                </td>
              </tr>
            </table>

            <h2><?php esc_html_e('Stile Popup (globale)', 'attivita-mappa'); ?></h2>
            <p class="description"><?php esc_html_e('Queste impostazioni si applicano a tutti i popup delle attività.', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('URL Google Font', 'attivita-mappa'); ?></th>
                <td><input type="url" name="am_popup_google_font_url" value="<?php echo esc_attr($s['popup_google_font_url']); ?>" class="regular-text" placeholder="https://fonts.googleapis.com/css2?family=Roboto&display=swap" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Colore sfondo popup', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_popup_bg_color" value="<?php echo esc_attr($s['popup_bg_color']); ?>" class="regular-text" placeholder="#ffffff" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Colore testo popup', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_popup_text_color" value="<?php echo esc_attr($s['popup_text_color']); ?>" class="regular-text" placeholder="#222222" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Dimensione titolo (px)', 'attivita-mappa'); ?></th>
                <td><input type="number" name="am_popup_title_font_size" value="<?php echo esc_attr($s['popup_title_font_size']); ?>" class="small-text" min="10" max="48" step="1" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Dimensione estratto (px)', 'attivita-mappa'); ?></th>
                <td><input type="number" name="am_popup_excerpt_font_size" value="<?php echo esc_attr($s['popup_excerpt_font_size']); ?>" class="small-text" min="8" max="32" step="1" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Colore sfondo bottone', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_popup_button_bg_color" value="<?php echo esc_attr($s['popup_button_bg_color']); ?>" class="regular-text" placeholder="#0073aa" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Colore testo bottone', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_popup_button_text_color" value="<?php echo esc_attr($s['popup_button_text_color']); ?>" class="regular-text" placeholder="#ffffff" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Colore sfondo bottone (hover)', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_popup_button_hover_bg_color" value="<?php echo esc_attr($s['popup_button_hover_bg_color']); ?>" class="regular-text" placeholder="#005177" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Colore testo bottone (hover)', 'attivita-mappa'); ?></th>
                <td><input type="text" name="am_popup_button_hover_text_color" value="<?php echo esc_attr($s['popup_button_hover_text_color']); ?>" class="regular-text" placeholder="#ffffff" /></td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Template popup desktop (ID template Elementor)', 'attivita-mappa'); ?></th>
                <td><input type="number" name="am_desktop_popup_template_id" value="<?php echo esc_attr($s['desktop_popup_template_id']); ?>" class="regular-text" placeholder="1234" />
                  <p class="description"><?php esc_html_e('Se impostato, il popup desktop del marker mostrerà l\'output del template selezionato con il contenuto dell\'attività.', 'attivita-mappa'); ?></p>
                </td>
              </tr>
            </table>

            <p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e('Salva modifiche', 'attivita-mappa'); ?></button></p>

            <hr />
            <p><strong>Shortcode:</strong> [attivita_categorie] — <?php esc_html_e('Mostra una tendina con le categorie. Cambiando valore, filtra i marker sulla mappa.', 'attivita-mappa'); ?></p>
          </form>
        </div>
        <?php
    }

    public function register_rest_routes(){
        register_rest_route('attivita-mappa/v1', '/suggest', [
            'methods' => 'GET',
            'callback' => [$this, 'rest_api_suggest'],
            'permission_callback' => '__return_true',
            'args' => [
                's' => ['type'=>'string','required'=>false],
                'cat' => ['type'=>'string','required'=>false],
                'limit' => ['type'=>'integer','required'=>false],
            ],
        ]);
        register_rest_route('attivita-mappa/v1', '/popup-template', [
            'methods' => 'GET',
            'callback' => [$this, 'rest_api_popup_template'],
            'permission_callback' => '__return_true',
            'args' => [
                'post_id' => ['type'=>'integer','required'=>true],
            ],
        ]);
    }

    public function rest_api_suggest(\WP_REST_Request $req){
        $s = trim((string)$req->get_param('s'));
        $cat = trim((string)$req->get_param('cat'));
        $limit = intval($req->get_param('limit'));
        if($limit <= 0 || $limit > 100) $limit = 20;
        $args = [
            'post_type' => self::POST_TYPE,
            'post_status' => 'publish',
            's' => $s,
            'posts_per_page' => $limit,
        ];
        if($cat !== ''){
            // accept slug or term_id
            $field = is_numeric($cat) ? 'term_id' : 'slug';
            $args['tax_query'] = [[
                'taxonomy' => self::TAXONOMY,
                'field' => $field,
                'terms' => $cat,
            ]];
        }
        $q = new \WP_Query($args);
        $out = [];
        foreach($q->posts as $p){
            $terms = wp_get_post_terms($p->ID, self::TAXONOMY, ['fields'=>'all']);
            $cats = array_map(function($t){
                return [
                    'term_id' => (int)$t->term_id,
                    'slug' => (string)$t->slug,
                    'name' => (string)$t->name,
                ];
            }, $terms);
            $fields = $this->get_fields($p->ID);
            if($fields['lat'] === '' || $fields['lng'] === ''){
                // Keep item discoverable for search filtering (list), even if marker may not exist
            }
            $out[] = [
                'id' => (int)$p->ID,
                'title' => get_the_title($p),
                'categories' => $cats,
            ];
        }
        return rest_ensure_response($out);
    }

    public function rest_api_popup_template(\WP_REST_Request $req){
        $post_id = intval($req->get_param('post_id'));
        if(!$post_id || get_post_type($post_id) !== self::POST_TYPE){
            return new \WP_Error('am_invalid_post', __('Attività non valida', 'attivita-mappa'), ['status'=>400]);
        }
        $s = $this->get_settings();
        $tpl_id = !empty($s['desktop_popup_template_id']) ? intval($s['desktop_popup_template_id']) : 0;
        if(!$tpl_id){
            return new \WP_Error('am_no_template', __('Nessun template configurato', 'attivita-mappa'), ['status'=>400]);
        }
        // Setup post context so dynamic tags/shortcodes can use current post
        global $post;
        $old_post = $post;
        $post = get_post($post_id);
        if(!$post){ return new \WP_Error('am_invalid_post', __('Attività non valida', 'attivita-mappa'), ['status'=>404]); }
        setup_postdata($post);
        // Render the Elementor template
        $shortcode = '[elementor-template id="'.intval($tpl_id).'"]';
        $html = do_shortcode($shortcode);
        // Reset global post
        wp_reset_postdata();
        $post = $old_post;
        // Return raw HTML
        // Return JSON object to avoid HTML being JSON-escaped as a string in REST output
        return rest_ensure_response([ 'html' => (string) $html ]);
    }

    public function rest_api_get_attivita($request) {
        // Get the ID of the post from the request parameters
        $post_id = isset($request['id']) ? absint($request['id']) : 0;

        // Check if the post ID is valid and the post exists
        if (empty($post_id) || !get_post($post_id)) {
            return new WP_Error('no_attivita', 'Attività non trovata', ['status' => 404]);
        }

        // Get the post object
        $post = get_post($post_id);

        // Check if the post is of the correct type
        if ($post->post_type !== self::POST_TYPE) {
            return new WP_Error('incorrect_type', 'Questo non è un\'attività', ['status' => 400]);
        }

        $fields = $this->get_fields($post->ID);
        $thumb_url = get_the_post_thumbnail_url($post->ID, 'full');

        // Get categories
        $categories = wp_get_post_terms($post->ID, self::TAXONOMY, ['fields' => 'all']);

        // Get gallery images
        $gallery_ids = array_filter(array_map('intval', explode(',', $fields['gallery'])));
        $gallery_urls = [];
        foreach ($gallery_ids as $img_id) {
            $img_url = wp_get_attachment_url($img_id);
            if ($img_url) {
                $gallery_urls[] = $img_url;
            }
        }

        $s = $this->get_settings();
        $marker_data = [
            'id' => $post->ID,
            'title' => get_the_title($post),
            'excerpt' => apply_filters('the_excerpt', get_the_excerpt($post)),
            'content' => apply_filters('the_content', $post->post_content),
            'permalink' => get_permalink($post),
            'lat' => (float) $fields['lat'],
            'lng' => (float) $fields['lng'],
            'sito' => esc_url($fields['sito']),
            'email' => sanitize_email($fields['email']),
            'phone' => sanitize_text_field($fields['phone']),
            'address' => sanitize_text_field($fields['address']),
            'facebook' => esc_url($fields['facebook']),
            'instagram' => esc_url($fields['instagram']),
            'thumb' => $thumb_url ?: '',
            'categories' => array_map(function($term){
                return [
                    'term_id' => (int) $term->term_id,
                    'slug'    => (string) $term->slug,
                    'name'    => (string) $term->name,
                ];
            }, $categories),
            'gallery' => $gallery_urls,
            'hours' => is_array($fields['hours']) ? $fields['hours'] : [],
            // Global popup style
            'popup_google_font_url' => esc_url($s['popup_google_font_url']),
            'popup_bg_color' => sanitize_text_field($s['popup_bg_color']),
            'popup_text_color' => sanitize_text_field($s['popup_text_color']),
            'popup_title_font_size' => ($s['popup_title_font_size'] !== '' ? (int) $s['popup_title_font_size'] : ''),
            'popup_excerpt_font_size' => ($s['popup_excerpt_font_size'] !== '' ? (int) $s['popup_excerpt_font_size'] : ''),
            'popup_button_bg_color' => sanitize_text_field($s['popup_button_bg_color']),
            'popup_button_text_color' => sanitize_text_field($s['popup_button_text_color']),
            'popup_button_hover_bg_color' => sanitize_text_field($s['popup_button_hover_bg_color']),
            'popup_button_hover_text_color' => sanitize_text_field($s['popup_button_hover_text_color']),
        ];

        return rest_ensure_response($marker_data);
    }

    /*
     * Generic shortcode to output an Attività field for Elementor or content
     * Usage: [attivita_field key="address" id="123" format="plain|link|mailto|tel" before="" after="" empty="hide|show"]
     */
    public function shortcode_attivita_field($atts, $content = null){
        $a = shortcode_atts([
            'key' => '',
            'id' => '',
            'format' => 'plain', // plain|link|mailto|tel
            'before' => '',
            'after' => '',
            'before_class' => '',
            'after_class' => '',
            // 'empty' is deprecated: field never renders when empty per new requirement
            'empty' => 'hide',
            'sep' => ', ', // for categories
        ], $atts, 'attivita_field');
        $key = strtolower(trim($a['key']));
        $post_id = 0;
        if ($a['id'] !== '') { $post_id = intval($a['id']); }
        if (!$post_id) { $post_id = get_the_ID(); }
        if (!$post_id) { return ''; }
        // Get post and ensure it exists
        $post = get_post($post_id);
        if (!$post) { return ''; }
        // Fetch fields
        $fields = $this->get_fields($post_id);
        $val = '';
        switch ($key) {
            case 'title': case 'post_title': $val = get_the_title($post_id); break;
            case 'excerpt': case 'post_excerpt': $val = get_the_excerpt($post_id); break;
            case 'content': case 'post_content': $val = apply_filters('the_content', $post->post_content); break;
            case 'permalink': case 'url': $val = get_permalink($post_id); break;
            case 'address': case 'indirizzo': $val = isset($fields['address']) ? $fields['address'] : ''; break;
            case 'website': case 'sito': $val = isset($fields['sito']) ? $fields['sito'] : ''; break;
            case 'email': $val = isset($fields['email']) ? $fields['email'] : ''; break;
            case 'phone': case 'telefono': $val = isset($fields['phone']) ? $fields['phone'] : ''; break;
            case 'facebook': $val = isset($fields['facebook']) ? $fields['facebook'] : ''; break;
            case 'instagram': $val = isset($fields['instagram']) ? $fields['instagram'] : ''; break;
            case 'categories': case 'cats':
                $terms = wp_get_post_terms($post_id, self::TAXONOMY, ['fields' => 'names']);
                if (!is_wp_error($terms) && !empty($terms)) { $val = implode($a['sep'], $terms); }
                break;
            default:
                // Allow direct meta access via am_* keys, e.g., key="am_address"
                if ($key && strpos($key, 'am_') === 0) {
                    $meta = get_post_meta($post_id, $key, true);
                    $val = is_string($meta) ? $meta : '';
                }
                break;
        }
        $val = is_string($val) ? trim($val) : '';
        // New requirement: do not render the field if the string is empty, regardless of `empty` attribute
        if ($val === '') { return ''; }

        $out = '';
        $format = strtolower($a['format']);

        // First: if this is a contact/social field and an icon is configured, always render the icon link
        if (in_array($key, ['facebook','instagram','website','sito','email','phone','telefono'])) {
            $s = $this->get_settings();
            $conf = [
                'facebook' => ['url' => isset($s['social_facebook_icon_url']) ? (string)$s['social_facebook_icon_url'] : '', 'size' => isset($s['social_facebook_icon_size']) ? intval($s['social_facebook_icon_size']) : 18, 'href' => esc_url($val), 'target' => '_blank', 'rel' => 'noopener'],
                'instagram' => ['url' => isset($s['social_instagram_icon_url']) ? (string)$s['social_instagram_icon_url'] : '', 'size' => isset($s['social_instagram_icon_size']) ? intval($s['social_instagram_icon_size']) : 18, 'href' => esc_url($val), 'target' => '_blank', 'rel' => 'noopener'],
                'website' => ['url' => isset($s['social_website_icon_url']) ? (string)$s['social_website_icon_url'] : '', 'size' => isset($s['social_website_icon_size']) ? intval($s['social_website_icon_size']) : 18, 'href' => esc_url($val), 'target' => '_blank', 'rel' => 'noopener'],
                'sito'    => ['url' => isset($s['social_website_icon_url']) ? (string)$s['social_website_icon_url'] : '', 'size' => isset($s['social_website_icon_size']) ? intval($s['social_website_icon_size']) : 18, 'href' => esc_url($val), 'target' => '_blank', 'rel' => 'noopener'],
                'email'   => ['url' => isset($s['social_email_icon_url']) ? (string)$s['social_email_icon_url'] : '', 'size' => isset($s['social_email_icon_size']) ? intval($s['social_email_icon_size']) : 18, 'href' => 'mailto:' . esc_attr($val), 'target' => '_self', 'rel' => ''],
                'phone'   => ['url' => isset($s['social_phone_icon_url']) ? (string)$s['social_phone_icon_url'] : '', 'size' => isset($s['social_phone_icon_size']) ? intval($s['social_phone_icon_size']) : 18, 'href' => 'tel:' . esc_attr(preg_replace('/\s+/', '', $val)), 'target' => '_self', 'rel' => ''],
                'telefono'=> ['url' => isset($s['social_phone_icon_url']) ? (string)$s['social_phone_icon_url'] : '', 'size' => isset($s['social_phone_icon_size']) ? intval($s['social_phone_icon_size']) : 18, 'href' => 'tel:' . esc_attr(preg_replace('/\s+/', '', $val)), 'target' => '_self', 'rel' => ''],
            ];
            $k = isset($conf[$key]) ? $key : (in_array($key, ['sito']) ? 'sito' : $key);
            if (isset($conf[$k]) && $conf[$k]['url'] !== '') {
                $icon_size = $conf[$k]['size'];
                if ($icon_size < 10) { $icon_size = 10; }
                if ($icon_size > 96) { $icon_size = 96; }
                $style = 'width:' . $icon_size . 'px;height:' . $icon_size . 'px;object-fit:contain;vertical-align:middle;';
                $alt = in_array($key, ['website','sito']) ? 'Website' : ucfirst($key);
                $icon_html = '<img src="' . esc_url($conf[$k]['url']) . '" alt="' . esc_attr($alt) . '" style="' . esc_attr($style) . '" />';
                $target = $conf[$k]['target']; $rel = $conf[$k]['rel']; $href = $conf[$k]['href'];
                $rel_attr = $rel !== '' ? ' rel="' . esc_attr($rel) . '"' : '';
                $out = '<a href="' . $href . '" target="' . esc_attr($target) . '"' . $rel_attr . ' aria-label="' . esc_attr($alt) . '">' . $icon_html . '</a>';
            }
        }

        if ($out === '') {
            if (in_array($key, ['permalink','url']) && ($format === 'plain' || $format === 'link')) {
                $url = esc_url($val);
                $label = esc_html(get_the_title($post_id));
                $out = '<a href="' . $url . '">' . $label . '</a>';
            } elseif (in_array($key, ['website','sito']) && ($format === 'link' || $format === 'plain')){
                $url = esc_url($val);
                $label = esc_html($val);
                if ($format === 'link') { $out = '<a href="' . $url . '" target="_blank" rel="noopener">' . $label . '</a>'; }
                else { $out = $label; }
            } elseif ($key === 'email') {
                if ($format === 'mailto' || $format === 'link') { $out = '<a href="mailto:' . esc_attr($val) . '">' . esc_html($val) . '</a>'; }
                else { $out = esc_html($val); }
            } elseif (in_array($key, ['phone','telefono'])) {
                if ($format === 'tel' || $format === 'link') { $out = '<a href="tel:' . esc_attr(preg_replace('/\s+/', '', $val)) . '">' . esc_html($val) . '</a>'; }
                else { $out = esc_html($val); }
            } elseif ($key === 'categories' || $key === 'cats') {
                $out = esc_html($val);
            } elseif ($key === 'content' || $key === 'post_content') {
                $out = $val; // allow HTML
            } else {
                $out = esc_html($val);
            }
        }

        // TranslatePress support for before/after; also allow CSS classes for before/after wrappers
        $before_txt = isset($a['before']) ? (string)$a['before'] : '';
        $after_txt  = isset($a['after']) ? (string)$a['after'] : '';
        if ($before_txt !== '') { $before_txt = $this->trp_translate($before_txt, 'shortcode:attivita_field|part:before'); }
        if ($after_txt !== '')  { $after_txt  = $this->trp_translate($after_txt,  'shortcode:attivita_field|part:after'); }
        $before_html = '';
        $after_html  = '';
        if ($before_txt !== '') {
            $cls = trim((string)$a['before_class']);
            $before_html = $cls !== '' ? ('<span class="' . esc_attr($cls) . '">' . esc_html($before_txt) . '</span>') : esc_html($before_txt);
        }
        if ($after_txt !== '') {
            $cls = trim((string)$a['after_class']);
            $after_html = $cls !== '' ? ('<span class="' . esc_attr($cls) . '">' . esc_html($after_txt) . '</span>') : esc_html($after_txt);
        }

        // If no before text was provided (or failed to parse) but a before_class is set,
        // apply that class to the main output as a graceful fallback.
        if ($before_html === '' && !empty($a['before_class'])) {
            $cls = trim((string)$a['before_class']);
            if ($cls !== '') {
                $out = '<span class="' . esc_attr($cls) . '">' . $out . '</span>';
            }
        }
        return $before_html . $out . $after_html;
    }

    // Alias helpers
    public function shortcode_attivita_address($atts){ $atts['key'] = 'address'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_website($atts){ $atts['key'] = 'website'; if(!isset($atts['format'])) $atts['format']='link'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_email($atts){ $atts['key'] = 'email'; if(!isset($atts['format'])) $atts['format']='mailto'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_phone($atts){ $atts['key'] = 'phone'; if(!isset($atts['format'])) $atts['format']='tel'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_categories_field($atts){ $atts['key'] = 'categories'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_permalink($atts){ $atts['key'] = 'permalink'; if(!isset($atts['format'])) $atts['format']='link'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_title($atts){ $atts['key'] = 'title'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_excerpt($atts){ $atts['key'] = 'excerpt'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_instagram($atts){ $atts['key'] = 'instagram'; if(!isset($atts['format'])) $atts['format']='link'; return $this->shortcode_attivita_field($atts); }
    public function shortcode_attivita_facebook($atts){ $atts['key'] = 'facebook'; if(!isset($atts['format'])) $atts['format']='link'; return $this->shortcode_attivita_field($atts); }

    // Touch-friendly gallery shortcode: [attivita_gallery id="" size="large" class=""]
    public function shortcode_attivita_gallery($atts){
        $a = shortcode_atts([
            'id' => '',
            'size' => '',
            'class' => '',
            'duration' => '5000',
        ], $atts, 'attivita_gallery');
        $post_id = $a['id'] !== '' ? intval($a['id']) : get_the_ID();
        if(!$post_id){ return ''; }
        $fields = $this->get_fields($post_id);
        $ids = array_filter(array_map('intval', explode(',', (string)$fields['gallery'])));
        if(empty($ids)){ return ''; }
        $s = $this->get_settings();
        $size = $a['size'] !== '' ? sanitize_key($a['size']) : (isset($s['gallery_image_size']) ? $s['gallery_image_size'] : 'large');
        $duration = max(1000, intval($a['duration']));
        $imgs = [];
        foreach($ids as $id){
            $src = wp_get_attachment_image_src($id, $size);
            if($src){ $imgs[] = [ 'url' => $src[0], 'w' => $src[1], 'h' => $src[2] ]; }
        }
        if(empty($imgs)){ return ''; }
        static $once = false;
        $html = '';
        if(!$once){
            $once = true;
            $html .= '<style>'
                . '.am-touch-gallery{position:relative}'
                . '.am-touch-gallery .am-track{display:flex;overflow-x:hidden;scroll-snap-type:x mandatory;gap:8px;padding-bottom:6px;scroll-behavior:smooth}'
                . '.am-touch-gallery .am-slide{flex:0 0 100%;scroll-snap-align:center;scroll-snap-stop:always}'
                . '.am-touch-gallery img{width:100%;height:auto;display:block;border-radius:4px;user-select:auto;pointer-events:auto}'
                . '.am-touch-gallery .am-nav{position:absolute;top:50%;left:0;right:0;display:flex;justify-content:space-between;transform:translateY(-50%);pointer-events:none}'
                . '.am-touch-gallery .am-btn{pointer-events:auto;background:rgba(0,0,0,.5);color:#fff;border:0;width:36px;height:36px;border-radius:18px;display:flex;align-items:center;justify-content:center;cursor:pointer}'
                . '@media (min-width: 720px){ .am-touch-gallery .am-slide{flex:0 0 70%} }'
                . '</style>';
            $html .= '<script>'
                . '(function(){function next(c){var t=c.querySelector(".am-track");if(!t)return;var w=t.clientWidth;var end=(t.scrollLeft + w) >= (t.scrollWidth - 2); if(end){t.scrollTo({left:0,behavior:"smooth"});} else {t.scrollBy({left:w,behavior:"smooth"});}}'
                . 'document.addEventListener("click",function(e){var b=e.target.closest(".am-btn"); if(!b) return; var g=b.closest(".am-touch-gallery"); if(!g) return; e.preventDefault(); var dir=b.classList.contains("next")?1:-1; var t=g.querySelector(".am-track"); if(!t)return; var w=t.clientWidth; if(dir>0){ var end=(t.scrollLeft + w) >= (t.scrollWidth - 2); if(end){t.scrollTo({left:0,behavior:"smooth"});} else {t.scrollBy({left:w,behavior:"smooth"});} } else { var atStart=t.scrollLeft<=2; if(atStart){t.scrollTo({left:t.scrollWidth,behavior:"smooth"});} else {t.scrollBy({left:-w,behavior:"smooth"});} } });'
                . 'function autoplay(){ document.querySelectorAll(".am-touch-gallery[data-duration]").forEach(function(g){ var dur=parseInt(g.getAttribute("data-duration"),10)||5000; if(g._amTimer) return; g._amTimer=setInterval(function(){ next(g); }, dur); }); }'
                . 'document.addEventListener("DOMContentLoaded", autoplay);})();'
                . '</script>';
        }
        $cls = 'am-touch-gallery' . ($a['class']? (' '.sanitize_html_class($a['class'])) : '');
        $html .= '<div class="'.$cls.'" data-duration="'.$duration.'">';
        $html .= '<div class="am-track">';
        foreach($imgs as $im){
            $html .= '<div class="am-slide"><img src="'.esc_url($im['url']).'" alt="" loading="lazy"/></div>';
        }
        $html .= '</div>';
        $html .= '<div class="am-nav"><button class="am-btn prev" aria-label="Precedente">‹</button><button class="am-btn next" aria-label="Successiva">›</button></div>';
        $html .= '</div>';
        return $html;
    }

    // Weekly hours shortcode: [attivita_orari id="" class="" show_labels="1"]
    public function shortcode_attivita_orari($atts){
        $a = shortcode_atts([
            'id' => '',
            'class' => '',
            'show_labels' => '1',
        ], $atts, 'attivita_orari');
        $post_id = $a['id'] !== '' ? intval($a['id']) : get_the_ID();
        if(!$post_id){ return ''; }
        $fields = $this->get_fields($post_id);
        $hours = isset($fields['hours']) && is_array($fields['hours']) ? $fields['hours'] : [];
        $days = [
            'mon' => __('Lunedì', 'attivita-mappa'),
            'tue' => __('Martedì', 'attivita-mappa'),
            'wed' => __('Mercoledì', 'attivita-mappa'),
            'thu' => __('Giovedì', 'attivita-mappa'),
            'fri' => __('Venerdì', 'attivita-mappa'),
            'sat' => __('Sabato', 'attivita-mappa'),
            'sun' => __('Domenica', 'attivita-mappa'),
        ];
        $lbl_morning = $this->trp_translate(__('Mattina', 'attivita-mappa'), 'hours:morning');
        $lbl_afternoon = $this->trp_translate(__('Pomeriggio', 'attivita-mappa'), 'hours:afternoon');
        $lbl_cont = $this->trp_translate(__('Orario continuato', 'attivita-mappa'), 'hours:continuato');
        $lbl_closed = $this->trp_translate(__('Chiuso', 'attivita-mappa'), 'hours:chiuso');
        $lbl_na = $this->trp_translate(__('- Orario non disponibile', 'attivita-mappa'), 'hours:nd');
        $html = '<div class="am-orari'.($a['class']?(' '.esc_attr($a['class'])):'').'">';
        $html .= '<ul class="am-orari-list">';
        foreach($days as $k=>$dlabel){
            $row = isset($hours[$k]) ? $hours[$k] : [];
            // Backward compatibility
            if(empty($row['morning_open']) && !empty($row['morning_from'])){ $row['morning_open'] = $row['morning_from']; }
            if(empty($row['morning_close']) && (!empty($row['morning_to']) || !empty($row['morning_from']))){ $row['morning_close'] = isset($row['morning_to']) ? $row['morning_to'] : '13:00'; }
            if(empty($row['afternoon_open']) && (!empty($row['afternoon_from']) || !empty($row['afternoon_to']))){ $row['afternoon_open'] = isset($row['afternoon_from']) ? $row['afternoon_from'] : '13:00'; }
            if(empty($row['afternoon_close']) && !empty($row['afternoon_to'])){ $row['afternoon_close'] = $row['afternoon_to']; }
            $mo = isset($row['morning_open']) ? $row['morning_open'] : '';
            $mc = isset($row['morning_close']) ? $row['morning_close'] : '';
            $ao = isset($row['afternoon_open']) ? $row['afternoon_open'] : '';
            $ac = isset($row['afternoon_close']) ? $row['afternoon_close'] : '';
            $cont = !empty($row['continuato']);
            $closed = !empty($row['chiuso']);
            $html .= '<li class="am-orari-item am-orari-'.esc_attr($k).'">';
            $html .= '<span class="am-orari-day">'.esc_html($this->trp_translate($dlabel, 'hours:day:'.$k)).'</span> ';
            if($closed){
                $html .= '<span class="am-orari-closed">'.esc_html($lbl_closed).'</span>';
            } elseif($cont){
                if($mo!=='' && $ac!==''){
                    $html .= '<span class="am-orari-continuato">'.esc_html($lbl_cont).': '.esc_html($mo).'–'.esc_html($ac).'</span>';
                } else {
                    $html .= '<span class="am-orari-na">'.esc_html($lbl_na).'</span>';
                }
            } else {
                $segments = [];
                if($mo!=='' && $mc!==''){
                    $segments[] = '<span class="am-orari-morning">'.esc_html($lbl_morning).': '.esc_html($mo).'–'.esc_html($mc).'</span>';
                }
                if($ao!=='' && $ac!==''){
                    $segments[] = '<span class="am-orari-afternoon">'.esc_html($lbl_afternoon).': '.esc_html($ao).'–'.esc_html($ac).'</span>';
                }
                if(!empty($segments)){
                    $html .= implode(' ', $segments);
                } else {
                    $html .= '<span class="am-orari-na">'.esc_html($lbl_na).'</span>';
                }
            }
            $html .= '</li>';
        }
        $html .= '</ul></div>';
        return $html;
    }

    // Directions link shortcode: [attivita_directions id="" label="Indicazioni" class="" target="_blank"]
    public function shortcode_attivita_directions($atts){
        $a = shortcode_atts([
            'id' => '',
            'label' => __('Indicazioni', 'attivita-mappa'),
            'class' => 'am-btn',
            'target' => '_blank',
        ], $atts, 'attivita_directions');
        $post_id = 0;
        if ($a['id'] !== '') { $post_id = intval($a['id']); }
        if (!$post_id) { $post_id = get_the_ID(); }
        if (!$post_id) { return ''; }
        $fields = $this->get_fields($post_id);
        $lat = isset($fields['lat']) ? trim((string)$fields['lat']) : '';
        $lng = isset($fields['lng']) ? trim((string)$fields['lng']) : '';
        if ($lat === '' || $lng === '') { return ''; }
        $dest = rawurlencode($lat . ',' . $lng);
        $url = 'https://www.google.com/maps/dir/?api=1&destination=' . $dest;
        $label = $this->trp_translate($a['label'], 'shortcode:attivita_directions|label');
        $target = in_array($a['target'], ['_self','_blank']) ? $a['target'] : '_blank';
        return '<a class="'.esc_attr($a['class']).'" href="'.esc_url($url).'" target="'.esc_attr($target).'" rel="noopener">'.esc_html($label).'</a>';
    }

    // Button shortcode: [attivita_scheda_completa id="" label="Scheda completa" class="am-btn am-btn-more" target="_self"]
    public function shortcode_attivita_scheda_completa($atts){
        $a = shortcode_atts([
            'id' => '',
            'label' => __('Scheda completa', 'attivita-mappa'),
            'class' => 'am-btn am-btn-more',
            'target' => '_self',
        ], $atts, 'attivita_scheda_completa');
        $post_id = 0;
        if ($a['id'] !== '') { $post_id = intval($a['id']); }
        if (!$post_id) { $post_id = get_the_ID(); }
        if (!$post_id) { return ''; }
        $url = get_permalink($post_id);
        if (!$url) { return ''; }
        $label = $this->trp_translate($a['label'], 'shortcode:attivita_scheda_completa|label');
        $target = in_array($a['target'], ['_self','_blank']) ? $a['target'] : '_self';
        $rel = ($target === '_blank') ? ' rel="noopener"' : '';
        return '<a class="'.esc_attr($a['class']).'" href="'.esc_url($url).'" target="'.esc_attr($target).'"'.$rel.'>'.esc_html($label).'</a>';
    }

    public function shortcode_attivita_mappa($atts) {
        $atts = shortcode_atts([
            'category' => '',
        ], $atts, 'attivita_mappa');

        $args = [
            'post_type' => self::POST_TYPE,
            'posts_per_page' => -1,
            'meta_query' => [
                [ 'key' => 'am_lat', 'value' => '', 'compare' => '!=' ],
                [ 'key' => 'am_lng', 'value' => '', 'compare' => '!=' ],
            ]
        ];
        if (!empty($atts['category'])) {
            $args['tax_query'] = [[
                'taxonomy' => self::TAXONOMY,
                'field' => 'slug',
                'terms' => $atts['category'],
            ]];
        }

        $activities = get_posts($args);
        $markers = [];
        $minLat = 90.0; $maxLat = -90.0; $minLng = 180.0; $maxLng = -180.0;
        foreach ($activities as $post) {
            setup_postdata($post);
            $fields = $this->get_fields($post->ID);
            $lat = (float) $fields['lat'];
            $lng = (float) $fields['lng'];
            if ($lat === 0.0 && $lng === 0.0) { continue; }
            if ($lat < $minLat) $minLat = $lat; if ($lat > $maxLat) $maxLat = $lat;
            if ($lng < $minLng) $minLng = $lng; if ($lng > $maxLng) $maxLng = $lng;

            $thumb_url = get_the_post_thumbnail_url($post->ID, 'full');
            $categories = wp_get_post_terms($post->ID, self::TAXONOMY, ['fields' => 'all']);
            $gallery_ids = array_filter(array_map('intval', explode(',', $fields['gallery'])));
            $gallery_urls = [];
            foreach ($gallery_ids as $img_id) {
                $img_url = wp_get_attachment_url($img_id);
                if ($img_url) { $gallery_urls[] = $img_url; }
            }
            $s = $this->get_settings();
            // Determine category icon using the most specific (deepest) assigned category only
            // Do NOT fallback to parent icons: use the precise category icon or none
            $icon_url = '';
            if (!empty($categories)) {
                $deepest = null; $maxDepth = -1;
                foreach ($categories as $t) {
                    $depth = 0;
                    $parent = (int) $t->parent;
                    // Walk up the tree to measure depth
                    while ($parent) {
                        $depth++;
                        $parent_term = get_term($parent, self::TAXONOMY);
                        if (!$parent_term || is_wp_error($parent_term)) { break; }
                        // Prevent potential infinite loops if corrupted data
                        if ((int)$parent_term->parent === (int)$parent) { break; }
                        $parent = (int) $parent_term->parent;
                    }
                    if ($depth > $maxDepth) { $maxDepth = $depth; $deepest = $t; }
                }
                if ($deepest) {
                    $icon_url = get_term_meta($deepest->term_id, 'am_marker_icon', true) ?: '';
                }
            }
            $markers[] = [
                'id' => $post->ID,
                'title' => get_the_title($post),
                'excerpt' => apply_filters('the_excerpt', get_the_excerpt($post)),
                'content' => apply_filters('the_content', $post->post_content),
                'permalink' => get_permalink($post),
                'lat' => $lat,
                'lng' => $lng,
                'sito' => esc_url($fields['sito']),
                'email' => sanitize_email($fields['email']),
                'phone' => sanitize_text_field($fields['phone']),
                'address' => sanitize_text_field($fields['address']),
                'facebook' => esc_url($fields['facebook']),
                'instagram' => esc_url($fields['instagram']),
                'thumb' => $thumb_url ?: '',
                'categories' => array_map(function($term){
                    return [ 'term_id' => (int)$term->term_id, 'slug' => (string)$term->slug, 'name' => (string)$term->name ];
                }, $categories),
                'gallery' => $gallery_urls,
                'icon_url' => esc_url($icon_url),
                'hours' => is_array($fields['hours']) ? $fields['hours'] : [],
                // Global popup style
                'popup_google_font_url' => esc_url($s['popup_google_font_url']),
                'popup_bg_color' => sanitize_text_field($s['popup_bg_color']),
                'popup_text_color' => sanitize_text_field($s['popup_text_color']),
                'popup_title_font_size' => ($s['popup_title_font_size'] !== '' ? (int)$s['popup_title_font_size'] : ''),
                'popup_excerpt_font_size' => ($s['popup_excerpt_font_size'] !== '' ? (int)$s['popup_excerpt_font_size'] : ''),
                'popup_button_bg_color' => sanitize_text_field($s['popup_button_bg_color']),
                'popup_button_text_color' => sanitize_text_field($s['popup_button_text_color']),
                'popup_button_hover_bg_color' => sanitize_text_field($s['popup_button_hover_bg_color']),
                'popup_button_hover_text_color' => sanitize_text_field($s['popup_button_hover_text_color']),
            ];
        }
        wp_reset_postdata();

        // Define target neighborhood bounds (fixed rectangle)
        $target_minLat = 45.070000;
        $target_maxLat = 45.106500;
        $target_minLng = 7.668000;
        $target_maxLng = 7.724000;
        $center = [ ($target_minLat + $target_maxLat)/2.0, ($target_minLng + $target_maxLng)/2.0 ];
        // JS inBounds expects min[0]=minLat, max[0]=maxLat, min[1]=minLng, max[1]=maxLng
        $bounds = [ 'min' => [ $target_minLat, $target_minLng ], 'max' => [ $target_maxLat, $target_maxLng ] ];

        // Localize data for JS
        $data = [
            'markers' => $markers,
            'config' => [
                'defaultCenter' => $center,
                'zoom' => 13,
                'bounds' => $bounds,
                'modal' => [
                    'header_height' => (function($val){ $v = intval($val); if($v < 50) $v = 50; if($v > 100) $v = 100; return $v; })($s['mobile_modal_header_height']),
                    'header_vh' => (function($val){ $v = intval($val); if($v < 20) $v = 20; if($v > 50) $v = 50; return $v; })($s['mobile_modal_header_vh']),
                    'show_more_mobile' => !empty($s['mobile_modal_show_more']) ? true : false,
                    'width' => (int)$s['mobile_modal_width'],
                    'height' => (int)$s['mobile_modal_height'],
                    'show_directions' => !empty($s['mobile_modal_show_directions']) ? true : false,
                    'directions_label' => $this->trp_translate($s['mobile_modal_directions_label'], 'modal:directions_label'),
                    'directions_icon' => $s['mobile_modal_directions_icon'],
                ],
                'cluster' => [
                    'enabled' => !empty($s['cluster_enabled']) ? true : false,
                    'options' => [
                        'disableClusteringAtZoom' => ($s['cluster_disable_at_zoom'] !== '' ? (int)$s['cluster_disable_at_zoom'] : ''),
                        'maxClusterRadius' => ($s['cluster_max_radius'] !== '' ? (int)$s['cluster_max_radius'] : ''),
                        'spiderfyOnMaxZoom' => !empty($s['cluster_spiderfy_on_max']) ? true : false,
                        'showCoverageOnHover' => !empty($s['cluster_show_coverage']) ? true : false,
                        'zoomToBoundsOnClick' => !empty($s['cluster_zoom_to_bounds']) ? true : false,
                    ],
                ],
                'desktop_popup_template' => [
                    'id' => (int) ($s['desktop_popup_template_id'] ? $s['desktop_popup_template_id'] : 0),
                    'endpoint' => esc_url_raw( rest_url('attivita-mappa/v1/popup-template') ),
                ],
                'hours' => [
                    'undefined_as_open' => !empty($s['hours_undefined_as_open']) ? true : false,
                ],
            ],
            'i18n' => [
                'no_results' => __('Nessuna attività trovata', 'attivita-mappa'),
                'categories' => __('Categorie', 'attivita-mappa'),
                'all_categories' => __('Tutte le categorie', 'attivita-mappa'),
                'open_website' => __('Apri sito', 'attivita-mappa'),
                'send_email' => __('Invia email', 'attivita-mappa'),
                'call' => __('Chiama', 'attivita-mappa'),
                'more' => __('Scopri di più', 'attivita-mappa'),
                'directions' => __('Indicazioni', 'attivita-mappa'),
                'open_now_only' => __('Mostra solo attività aperte ora', 'attivita-mappa'),
            ],
        ];
        wp_localize_script('am-map-js', 'AM_MAP_DATA', $data);

        // Enqueue desktop search assets (inline, not modal)
        wp_enqueue_style('am-search-style');
        wp_enqueue_script('am-search');
        $i18n = [
            'searching' => __('Ricerca…', 'attivita-mappa'),
            'no_results' => __('Nessun risultato', 'attivita-mappa'),
            'found_one' => __('%d attività trovata', 'attivita-mappa'),
            'found_many' => __('%d attività trovate', 'attivita-mappa'),
        ];
        wp_localize_script('am-search', 'AM_SEARCH_DATA', [
            'endpoint' => esc_url_raw( rest_url('attivita-mappa/v1/suggest') ),
            'i18n' => $i18n,
        ]);

        $map_id = 'am-map-' . uniqid();
        $s = $this->get_settings();
        $footer_h = $s['enable_footer'] ? $s['footer_height'] : '0px';

        // Build category select options (all terms)
        $terms = get_terms([
            'taxonomy' => self::TAXONOMY,
            'hide_empty' => true,
        ]);
        $cat_options_html = '';
        $all_label_search = $this->trp_translate($s['cat_dd_all_label'], 'search:categories_all_label');
        $cat_options_html .= '<option value="">'.esc_html($all_label_search).'</option>';
        if (!is_wp_error($terms)){
            foreach($terms as $t){
                $cat_options_html .= '<option value="'.esc_attr($t->slug).'">'.esc_html($t->name).'</option>';
            }
        }

        ob_start();
        // Sticky header output (Elementor template)
        if(!empty($s['enable_header']) && !empty($s['header_template_id'])){
            // Ensure the CSS var is available to the header itself; otherwise CSS defaults to 15vh.
            $header_vh_tmp = isset($s['header_vh']) ? intval($s['header_vh']) : 15;
            if($header_vh_tmp < 0) $header_vh_tmp = 0; if($header_vh_tmp > 50) $header_vh_tmp = 50;
            echo '<div class="am-sticky-header" style="--am-header-vh: '.esc_attr($header_vh_tmp).'vh;"><div class="am-sticky-header-inner">';
            echo do_shortcode('[elementor-template id="'.intval($s['header_template_id']).'"]');
            echo '</div></div>';
        }
        $mobile_map_vh = isset($s['mobile_map_vh']) ? intval($s['mobile_map_vh']) : 60;
        if($mobile_map_vh < 40) $mobile_map_vh = 40; if($mobile_map_vh > 100) $mobile_map_vh = 100;
        $mobile_search_vh = isset($s['mobile_search_vh']) ? intval($s['mobile_search_vh']) : 40;
        if($mobile_search_vh < 10) $mobile_search_vh = 10; if($mobile_search_vh > 60) $mobile_search_vh = 60;
        $header_vh = !empty($s['enable_header']) ? (isset($s['header_vh']) ? intval($s['header_vh']) : 15) : 0;
        if($header_vh < 0) $header_vh = 0; if($header_vh > 50) $header_vh = 50;
        // Map padding variables
        $pad_top = isset($s['map_pad_top']) ? max(0, intval($s['map_pad_top'])) : 0;
        $pad_right = isset($s['map_pad_right']) ? max(0, intval($s['map_pad_right'])) : 0;
        $pad_bottom = isset($s['map_pad_bottom']) ? max(0, intval($s['map_pad_bottom'])) : 0;
        $pad_left = isset($s['map_pad_left']) ? max(0, intval($s['map_pad_left'])) : 0;
        $mpad_top = isset($s['map_pad_m_top']) ? max(0, intval($s['map_pad_m_top'])) : 0;
        $mpad_right = isset($s['map_pad_m_right']) ? max(0, intval($s['map_pad_m_right'])) : 0;
        $mpad_bottom = isset($s['map_pad_m_bottom']) ? max(0, intval($s['map_pad_m_bottom'])) : 0;
        $mpad_left = isset($s['map_pad_m_left']) ? max(0, intval($s['map_pad_m_left'])) : 0;

        echo '<div class="am-map-layout" style="--am-footer-h: '.esc_attr($footer_h).'; --am-mobile-map-vh: '.esc_attr($mobile_map_vh).'vh; --am-mobile-search-vh: '.esc_attr($mobile_search_vh).'vh; --am-header-vh: '.esc_attr($header_vh).'vh;'
           .' --am-map-pad-top: '.esc_attr($pad_top).'px; --am-map-pad-right: '.esc_attr($pad_right).'px; --am-map-pad-bottom: '.esc_attr($pad_bottom).'px; --am-map-pad-left: '.esc_attr($pad_left).'px;'
           .' --am-map-pad-m-top: '.esc_attr($mpad_top).'px; --am-map-pad-m-right: '.esc_attr($mpad_right).'px; --am-map-pad-m-bottom: '.esc_attr($mpad_bottom).'px; --am-map-pad-m-left: '.esc_attr($mpad_left).'px;">';
        echo '  <div class="am-map-col">';
        echo '    <div id="' . esc_attr($map_id) . '" class="am-map"></div>';
        echo '  </div>';
        echo '  <aside class="am-side"><div class="am-side-inner">';
        $compact_scale = isset($s['mobile_search_compact_scale']) ? intval($s['mobile_search_compact_scale']) : 100;
        if($compact_scale < 60) $compact_scale = 60; if($compact_scale > 100) $compact_scale = 100;
        $compact_scale_float = $compact_scale / 100.0;
        echo '    <div class="am-search-form-wrap" style="--am-mobile-scale: '.esc_attr($compact_scale_float).';">';
        $form_id = 'am-search-form-' . $map_id;
        $input_id = 'am-search-input-' . $map_id;
        $cat_id = 'am-search-cat-' . $map_id;
        echo '      <form id="'.esc_attr($form_id).'" class="am-header-search-form" action="#" method="get" onsubmit="return false;">';
        echo '        <input type="search" id="'.esc_attr($input_id).'" class="am-search-input" placeholder="'.esc_attr__('Cerca attività…','attivita-mappa').'" autocomplete="off" />';
        echo '        <select id="'.esc_attr($cat_id).'" class="am-search-cat">'.$cat_options_html.'</select>';
        echo '        <button type="submit" class="am-search-submit">'.esc_html__('Cerca','attivita-mappa').'</button>';
        echo '        <button type="button" class="am-search-reset" aria-label="'.esc_attr__('Resetta ricerca','attivita-mappa').'" title="'.esc_attr__('Resetta','attivita-mappa').'">';
        echo '          <i class="fa fa-rotate-right" aria-hidden="true"></i>';
        echo '        </button>';
        echo '      </form>';
        echo '      <div class="am-search-feedback" aria-live="polite"></div>';
        echo '      <div class="am-search-results" aria-live="polite"></div>';
        echo '    </div>';
        echo '    <div class="am-open-now-filter"><label><input type="checkbox" class="am-open-now-checkbox" data-map-id="'.esc_attr($map_id).'"/> '.esc_html($this->trp_translate(__('Mostra solo attività aperte ora','attivita-mappa'), 'map:open_now_only')).'</label></div>';
        echo '    <div class="am-visible-list" data-map-id="'.esc_attr($map_id).'"></div>';
        echo '  </div></aside>';
        echo '</div>';

        // Mobile full-screen modal container
        // Prefer new vh-based height; fallback to px if not set
        $modal_header_vh = isset($s['mobile_modal_header_vh']) ? intval($s['mobile_modal_header_vh']) : 0;
        if($modal_header_vh > 0){ if($modal_header_vh < 20) $modal_header_vh = 20; if($modal_header_vh > 50) $modal_header_vh = 50; }
        $modal_header_h = isset($s['mobile_modal_header_height']) ? intval($s['mobile_modal_header_height']) : 100;
        if($modal_header_h < 50) $modal_header_h = 50; if($modal_header_h > 100) $modal_header_h = 100;
        $header_style_val = ($modal_header_vh > 0) ? ($modal_header_vh.'vh') : ($modal_header_h.'px');
        $modal_w = isset($s['mobile_modal_width']) ? intval($s['mobile_modal_width']) : 360;
        if($modal_w < 240) $modal_w = 240; if($modal_w > 800) $modal_w = 800;
        $modal_h = isset($s['mobile_modal_height']) ? intval($s['mobile_modal_height']) : 520;
        if($modal_h < 240) $modal_h = 240; if($modal_h > 1000) $modal_h = 1000;
        echo '<div class="am-mobile-modal" id="am-mobile-modal-'.esc_attr($map_id).'" aria-hidden="true" role="dialog" style="--am-modal-header-h: '.esc_attr($header_style_val).'; --am-modal-w: '.esc_attr($modal_w).'px; --am-modal-h: '.esc_attr($modal_h).'px">';
        echo '  <div class="am-mobile-modal__overlay" data-am-modal-close></div>';
        echo '  <div class="am-mobile-modal__content" role="document" aria-modal="true" tabindex="-1">';
        echo '    <button type="button" class="am-mobile-modal__close" aria-label="Chiudi" data-am-modal-close>&times;</button>';
        // Directions button placeholder (set href via JS on open)
        if(!empty($s['mobile_modal_show_directions'])){
          $dir_label = $this->trp_translate($s['mobile_modal_directions_label'], 'modal:directions_label');
          $icon_html = $s['mobile_modal_directions_icon'];
          echo '    <a class="am-mobile-modal__directions" id="am-mobile-modal-dir-'.esc_attr($map_id).'" href="#" target="_blank" rel="noopener" aria-label="'.esc_attr($dir_label).'" style="display:none">'. $icon_html .' <span class="am-mobile-modal__directions-label">'.esc_html($dir_label).'</span></a>';
        }
        echo '    <div class="am-mobile-modal__body"><!-- dynamic content injected by JS --></div>';
        echo '  </div>';
        echo '</div>';

        // Sticky footer (default layout)
        if($s['enable_footer'] && !empty($s['footer_template_id'])){
            echo '<div class="am-sticky-footer"><div class="am-sticky-footer-inner">';
            echo do_shortcode('[elementor-template id="'.intval($s['footer_template_id']).'"]');
            echo '</div></div>';
        }

        // Initialize AM_MAPS for JS boot
        echo '<script>(function(){window.AM_MAPS=window.AM_MAPS||[];AM_MAPS.push({id:"' . esc_js($map_id) . '"});})();</script>';
        // Configure search attachment for this instance
        $cfg_js = 'window.AM_SEARCHES=window.AM_SEARCHES||[];AM_SEARCHES.push({inputId:"'.esc_js($input_id).'",catSelectId:"'.esc_js($cat_id).'",modalId:""});';
        echo '<script>'.$cfg_js.'</script>';
        return ob_get_clean();
    }
    public function shortcode_attivita_categorie($atts){
        $s = $this->get_settings();
        $atts = shortcode_atts([
            'show_all' => $s['cat_dd_show_all'] ? '1' : '0',
            'all_label' => $s['cat_dd_all_label'],
            'class' => $s['cat_dd_class'],
            'width' => $s['cat_dd_width'],
            'name' => 'am-cat-dd',
            'id' => 'am-cat-dd-'.uniqid(),
        ], $atts, 'attivita_categorie');

        $terms = get_terms([
            'taxonomy' => self::TAXONOMY,
            'hide_empty' => true,
        ]);
        $style = $atts['width'] ? ' style="width:'.esc_attr($atts['width']).'"' : '';
        $html = '<select name="'.esc_attr($atts['name']).'" id="'.esc_attr($atts['id']).'" class="'.esc_attr($atts['class']).'"'.$style.'>';
        if($atts['show_all'] === '1'){
            $all_label_tr = $this->trp_translate($atts['all_label'], 'shortcode:categories_all_label');
            $html .= '<option value="">'.esc_html($all_label_tr).'</option>';
        }
        if(!is_wp_error($terms)){
            foreach($terms as $t){
                $html .= '<option value="'.esc_attr($t->slug).'">'.esc_html($t->name).'</option>';
            }
        }
        $html .= '</select>';
        // Inline script to dispatch global filter event on change
        $html .= '<script>(function(){var el=document.getElementById('.json_encode($atts['id']).');if(!el) return;el.addEventListener("change",function(){var slug=this.value;try{window.dispatchEvent(new CustomEvent("AM_FILTER_CATEGORY",{detail:{slug:slug}}));}catch(e){}});})();</script>';
        return $html;
    }

}

new AM_Attivita_Mappa_Plugin();
