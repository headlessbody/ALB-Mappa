<?php
/**
 * Plugin Name: Attività Mappa (Leaflet + CPT)
 * Description: Registra il CPT "Attività" con tassonomia gerarchica e shortcode [attivita_mappa] per mostrare una mappa Leaflet con clustering e geolocalizzazione.
 * Version: 1.1.0
 * Author: Junie (JetBrains)
 * Text Domain: attivita-mappa
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) { exit; }

class AM_Attivita_Mappa_Plugin {
    const POST_TYPE = 'attivita';
    const TAXONOMY = 'attivita_categoria';
    const VERSION = '1.0.1';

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
            <label for="am_gallery"><?php _e('Galleria (ID allegati separati da virgola)', 'attivita-mappa'); ?></label>
            <input type="text" id="am_gallery" name="am_gallery" value="<?php echo esc_attr($fields['gallery']); ?>" class="widefat" />
            <p class="description"><?php _e('Inserisci gli ID delle immagini (media) separati da virgola.', 'attivita-mappa'); ?></p>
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
    }

    private function get_fields($post_id) {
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
    }

    public function enqueue_assets() {
        $s = $this->get_settings();
        $cluster_enabled = !empty($s['cluster_enabled']);

        wp_enqueue_style('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4');
        if ($cluster_enabled) {
            wp_enqueue_style('leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css', [], '1.5.3');
            wp_enqueue_style('leaflet-markercluster-default', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css', [], '1.5.3');
        }
        wp_enqueue_style('am-map-styles', plugin_dir_url(__FILE__) . 'assets/map.css', [], self::VERSION);

        wp_enqueue_script('leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true);
        if ($cluster_enabled) {
            wp_enqueue_script('leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js', ['leaflet'], '1.5.3', true);
            wp_enqueue_script('am-map-js', plugin_dir_url(__FILE__) . 'assets/map.js', ['leaflet', 'leaflet-markercluster'], self::VERSION, true);
        } else {
            wp_enqueue_script('am-map-js', plugin_dir_url(__FILE__) . 'assets/map.js', ['leaflet'], self::VERSION, true);
        }

        // Search assets (autocomplete)
        wp_register_style('am-search-style', plugins_url('assets/search.css', __FILE__), [], self::VERSION);
        wp_register_script('am-search', plugins_url('assets/search.js', __FILE__), [], self::VERSION, true);
    }

    public function enqueue_admin_assets($hook) {
        $screen = get_current_screen();
        // Post editor assets
        if ('post.php' == $hook || 'post-new.php' == $hook) {
            if (is_object($screen) && $screen->post_type == self::POST_TYPE) {
                wp_enqueue_style('wp-color-picker');
                wp_enqueue_style('am-admin-styles', plugin_dir_url(__FILE__) . 'assets/admin.css', [], self::VERSION);
                wp_enqueue_script('am-admin-js', plugin_dir_url(__FILE__) . 'assets/admin.js', ['wp-color-picker', 'jquery'], self::VERSION, true);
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
            wp_enqueue_script('am-admin-js', plugin_dir_url(__FILE__) . 'assets/admin.js', ['jquery'], self::VERSION, true);
        }
    }

    private function get_settings(){
        $opt = get_option('am_settings', []);
        $defaults = [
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
            // Clustering (MarkerCluster)
            'cluster_enabled' => 0,
            'cluster_disable_at_zoom' => '', // empty = default
            'cluster_max_radius' => '', // empty = default
            'cluster_spiderfy_on_max' => 1,
            'cluster_show_coverage' => 0,
            'cluster_zoom_to_bounds' => 1,
            // Mobile modal settings
            'mobile_modal_header_image_url' => '',
            'mobile_modal_header_image_link' => '',
            'mobile_modal_header_height' => 100,
            'mobile_modal_header_vh' => 30,
            'mobile_modal_show_more' => 1,
        ];
        return wp_parse_args($opt, $defaults);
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
        wp_enqueue_script('am-admin-js', plugin_dir_url(__FILE__) . 'assets/admin.js', ['jquery'], self::VERSION, true);
        $saved = false;
        if (isset($_POST['am_settings_nonce']) && wp_verify_nonce($_POST['am_settings_nonce'], 'am_save_settings')){
            $opt = [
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
                // Clustering
                'cluster_enabled' => isset($_POST['am_cluster_enabled']) ? 1 : 0,
                'cluster_disable_at_zoom' => isset($_POST['am_cluster_disable_at_zoom']) ? sanitize_text_field($_POST['am_cluster_disable_at_zoom']) : '',
                'cluster_max_radius' => isset($_POST['am_cluster_max_radius']) ? sanitize_text_field($_POST['am_cluster_max_radius']) : '',
                'cluster_spiderfy_on_max' => isset($_POST['am_cluster_spiderfy_on_max']) ? 1 : 0,
                'cluster_show_coverage' => isset($_POST['am_cluster_show_coverage']) ? 1 : 0,
                'cluster_zoom_to_bounds' => isset($_POST['am_cluster_zoom_to_bounds']) ? 1 : 0,
                                // Mobile modal
                                'mobile_modal_header_image_url' => isset($_POST['am_mobile_modal_header_image_url']) ? esc_url_raw($_POST['am_mobile_modal_header_image_url']) : '',
                                'mobile_modal_header_image_link' => isset($_POST['am_mobile_modal_header_image_link']) ? esc_url_raw($_POST['am_mobile_modal_header_image_link']) : '',
                                'mobile_modal_header_height' => (function(){ $v = isset($_POST['am_mobile_modal_header_height']) ? intval($_POST['am_mobile_modal_header_height']) : 100; if($v < 50) $v = 50; if($v > 100) $v = 100; return $v; })(),
                                'mobile_modal_header_vh' => (function(){ $v = isset($_POST['am_mobile_modal_header_vh']) ? intval($_POST['am_mobile_modal_header_vh']) : 30; if($v < 20) $v = 20; if($v > 50) $v = 50; return $v; })(),
                                'mobile_modal_show_more' => isset($_POST['am_mobile_modal_show_more']) ? 1 : 0, 
            ];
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
            <p class="description"><?php esc_html_e('Quando l\'utente tocca un marker da mobile, si apre un modale a tutto schermo. Qui puoi impostare l\'immagine di intestazione e il link associato.', 'attivita-mappa'); ?></p>
            <table class="form-table" role="presentation">
              <tr>
                <th scope="row"><?php esc_html_e('URL immagine intestazione', 'attivita-mappa'); ?></th>
                <td>
                  <input type="url" id="am_mobile_modal_header_image_url" name="am_mobile_modal_header_image_url" value="<?php echo esc_attr($s['mobile_modal_header_image_url']); ?>" class="regular-text" placeholder="https://..." />
                  <button type="button" class="button am-image-upload" data-target="#am_mobile_modal_header_image_url"><?php esc_html_e('Scegli immagine', 'attivita-mappa'); ?></button>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Link immagine (facoltativo)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="url" id="am_mobile_modal_header_image_link" name="am_mobile_modal_header_image_link" value="<?php echo esc_attr($s['mobile_modal_header_image_link']); ?>" class="regular-text" placeholder="https://..." />
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Altezza immagine (vh)', 'attivita-mappa'); ?></th>
                <td>
                  <input type="number" id="am_mobile_modal_header_vh" name="am_mobile_modal_header_vh" value="<?php echo esc_attr( max(20, min(50, intval(isset($s['mobile_modal_header_vh']) ? $s['mobile_modal_header_vh'] : 30)))); ?>" class="small-text" min="20" max="50" step="1" />
                  <span class="description"><?php esc_html_e('Valori consentiti: 20–50 vh', 'attivita-mappa'); ?></span>
                </td>
              </tr>
              <tr>
                <th scope="row"><?php esc_html_e('Mostra pulsante "Scopri di più" su mobile', 'attivita-mappa'); ?></th>
                <td>
                  <label><input type="checkbox" name="am_mobile_modal_show_more" value="1" <?php checked(!empty($s['mobile_modal_show_more']), 1); ?>/> <?php esc_html_e('Sì, mostra il pulsante', 'attivita-mappa'); ?></label>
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
                    'header_image_url' => esc_url($s['mobile_modal_header_image_url']),
                    'header_image_link' => esc_url($s['mobile_modal_header_image_link']),
                    'header_height' => (function($val){ $v = intval($val); if($v < 50) $v = 50; if($v > 100) $v = 100; return $v; })($s['mobile_modal_header_height']),
                    'header_vh' => (function($val){ $v = intval($val); if($v < 20) $v = 20; if($v > 50) $v = 50; return $v; })($s['mobile_modal_header_vh']),
                    'show_more_mobile' => !empty($s['mobile_modal_show_more']) ? true : false,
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
        $cat_options_html .= '<option value="">'.esc_html__('Tutte le categorie','attivita-mappa').'</option>';
        if (!is_wp_error($terms)){
            foreach($terms as $t){
                $cat_options_html .= '<option value="'.esc_attr($t->slug).'">'.esc_html($t->name).'</option>';
            }
        }

        ob_start();
        echo '<div class="am-map-layout" style="--am-footer-h: '.esc_attr($footer_h).';">';
        echo '  <div class="am-map-col">';
        echo '    <div id="' . esc_attr($map_id) . '" class="am-map"></div>';
        echo '  </div>';
        echo '  <aside class="am-side"><div class="am-side-inner">';
        echo '    <div class="am-search-form-wrap">';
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
        echo '<div class="am-mobile-modal" id="am-mobile-modal-'.esc_attr($map_id).'" aria-hidden="true" role="dialog" style="--am-modal-header-h: '.esc_attr($header_style_val).'">';
        echo '  <div class="am-mobile-modal__overlay" data-am-modal-close></div>';
        echo '  <div class="am-mobile-modal__content" role="document" aria-modal="true" tabindex="-1">';
        echo '    <button type="button" class="am-mobile-modal__close" aria-label="Chiudi" data-am-modal-close>&times;</button>';
        echo '    <div class="am-mobile-modal__header">';
        echo '      <a class="am-mobile-modal__header-link" href="'.esc_url($s['mobile_modal_header_image_link']).'" target="_blank" rel="noopener">';
        echo '        <img class="am-mobile-modal__header-image" src="'.esc_url($s['mobile_modal_header_image_url']).'" alt="" />';
        echo '      </a>';
        echo '    </div>';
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
            $html .= '<option value="">'.esc_html($atts['all_label']).'</option>';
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
