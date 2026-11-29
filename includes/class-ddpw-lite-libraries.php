<?php
/** WordPress libraries independent of WooCommerce. Shared by both editions. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! class_exists( 'DDPW_Lite_Libraries', false ) ) {
final class DDPW_Lite_Libraries {
    private static $instances = [];
    private $edition, $file, $type, $slug, $shortcode;
    const FOLDER = 'application/vnd.google-apps.folder';
    const SHORTCUT = 'application/vnd.google-apps.shortcut';
    public static function boot( $edition, $file ) {
        if ( ! isset( self::$instances[$edition] ) ) { self::$instances[$edition] = new self( $edition, $file ); }
    }
    public static function instance( $edition ) { return self::$instances[$edition] ?? null; }
    private function __construct( $edition, $file ) {
        $this->edition = $edition; $this->file = $file; $this->type = 'ddpw_' . $edition . '_library'; $this->slug = 'ddpw-' . $edition; $this->shortcode = 'ddp_' . $edition . '_library';
        add_action( 'init', [ $this, 'register' ] );
        add_action( 'admin_menu', [ $this, 'menu' ], 30 );
        add_action( 'admin_enqueue_scripts', [ $this, 'admin_assets' ] );
        add_action( 'enqueue_block_editor_assets', [ $this, 'editor_assets' ] );
        add_action( 'admin_post_' . $this->slug . '_save', [ $this, 'save' ] );
        add_action( 'wp_ajax_' . $this->slug . '_browse', [ $this, 'browse' ] );

    }
    private function pro() { return false; }
    private function t( $s ) {
        // Literal gettext calls let WordPress translation tools discover library and JavaScript strings.
        switch ( $s ) {
            case 'Library is disabled.': return __( 'Library is disabled.', 'drive-downloads-lite' );
            case 'Library unavailable or inaccessible.': return __( 'Library unavailable or inaccessible.', 'drive-downloads-lite' );
            case 'Protected library — access rules apply on the published page.': return __( 'Protected library — access rules apply on the published page.', 'drive-downloads-lite' );
            case 'Preview — download buttons are inactive in the editor.': return __( 'Preview — download buttons are inactive in the editor.', 'drive-downloads-lite' );
            case '%d more items': return __( '%d more items', 'drive-downloads-lite' );
            case 'No libraries available.': return __( 'No libraries available.', 'drive-downloads-lite' );
            case 'Create and manage libraries in the Downloads menu. Access rules are enforced on the published page.': return __( 'Create and manage libraries in the Downloads menu. Access rules are enforced on the published page.', 'drive-downloads-lite' );
            case 'Accent color': return __( 'Accent color', 'drive-downloads-lite' );
            case 'Access and delivery': return __( 'Access and delivery', 'drive-downloads-lite' );

            case 'Access denied.': return __( 'Access denied.', 'drive-downloads-lite' );
            case 'Account unavailable.': return __( 'Account unavailable.', 'drive-downloads-lite' );
            case 'Add': return __( 'Add', 'drive-downloads-lite' );
            case 'Added to selection.': return __( 'Added to selection.', 'drive-downloads-lite' );
            case 'Already selected.': return __( 'Already selected.', 'drive-downloads-lite' );
            case 'Appearance': return __( 'Appearance', 'drive-downloads-lite' );
            case 'Back': return __( 'Back', 'drive-downloads-lite' );
            case 'Changing the account clears the current selection. Continue?': return __( 'Changing the account clears the current selection. Continue?', 'drive-downloads-lite' );
            case 'Choose a connected account, enter a library name and select 1–50 files or folders.': return __( 'Choose a connected account, enter a library name and select 1–50 files or folders.', 'drive-downloads-lite' );
            case 'Confirm that the selected links may be shared publicly.': return __( 'Confirm that the selected links may be shared publicly.', 'drive-downloads-lite' );
            case 'Connect Google Drive first.': return __( 'Connect Google Drive first.', 'drive-downloads-lite' );
            case 'Connect a Google account first.': return __( 'Connect a Google account first.', 'drive-downloads-lite' );
            case 'Connect a Google account in the plugin settings first.': return __( 'Connect a Google account in the plugin settings first.', 'drive-downloads-lite' );
            case 'Could not create library.': return __( 'Could not create library.', 'drive-downloads-lite' );
            case 'Could not delete library.': return __( 'Could not delete library.', 'drive-downloads-lite' );
            case 'Could not load files.': return __( 'Could not load files.', 'drive-downloads-lite' );
            case 'Could not save library.': return __( 'Could not save library.', 'drive-downloads-lite' );
            case 'Create and manage libraries in Downloads Lite > File libraries. Visitors open files and folders in Google Drive.': return __( 'Create and manage libraries in Downloads Lite > File libraries. Visitors open files and folders in Google Drive.', 'drive-downloads-lite' );
            case 'Create reusable Google Drive file libraries for pages and posts using blocks or shortcodes.': return __( 'Create reusable Google Drive file libraries for pages and posts using blocks or shortcodes.', 'drive-downloads-lite' );
            case 'Delete library': return __( 'Delete library', 'drive-downloads-lite' );
            case 'Delete this library permanently? Embedded libraries will stop displaying.': return __( 'Delete this library permanently? Embedded libraries will stop displaying.', 'drive-downloads-lite' );
            case 'Disconnected': return __( 'Disconnected', 'drive-downloads-lite' );
            case 'Download': return __( 'Download', 'drive-downloads-lite' );

            case 'Download button label': return __( 'Download button label', 'drive-downloads-lite' );
            case 'Drive Downloads Lite': return __( 'Drive Downloads Lite', 'drive-downloads-lite' );
            case 'Drive Downloads Pro': return __( 'Drive Downloads Pro', 'drive-downloads-lite' );
            case 'Drive library (Lite)': return __( 'Drive library (Lite)', 'drive-downloads-lite' );
            case 'Drive library (Pro)': return __( 'Drive library (Pro)', 'drive-downloads-lite' );
            case 'Edit library': return __( 'Edit library', 'drive-downloads-lite' );
            case 'Enable library': return __( 'Enable library', 'drive-downloads-lite' );
            case 'Explore Pro features': return __( 'Explore Pro features', 'drive-downloads-lite' );
            case 'File': return __( 'File', 'drive-downloads-lite' );
            case 'File libraries': return __( 'File libraries', 'drive-downloads-lite' );
            case 'File library': return __( 'File library', 'drive-downloads-lite' );
            case 'Filter files': return __( 'Filter files', 'drive-downloads-lite' );
            case 'Show file filter': return __( 'Show file filter', 'drive-downloads-lite' );
            case 'Allow visitors to filter files by name.': return __( 'Allow visitors to filter files by name.', 'drive-downloads-lite' );
            case 'Folder': return __( 'Folder', 'drive-downloads-lite' );
            case 'Google Drive account': return __( 'Google Drive account', 'drive-downloads-lite' );
            case 'Google Drive account unavailable.': return __( 'Google Drive account unavailable.', 'drive-downloads-lite' );
            case 'Google Drive could not return the files.': return __( 'Google Drive could not return the files.', 'drive-downloads-lite' );
            case 'Google Drive files': return __( 'Google Drive files', 'drive-downloads-lite' );
            case 'Grid': return __( 'Grid', 'drive-downloads-lite' );
            case 'I confirm these links may be public. Google Drive sharing must already allow visitors to open them.': return __( 'I confirm these links may be public. Google Drive sharing must already allow visitors to open them.', 'drive-downloads-lite' );
            case 'Invalid Google Drive response.': return __( 'Invalid Google Drive response.', 'drive-downloads-lite' );
            case 'Invalid folder.': return __( 'Invalid folder.', 'drive-downloads-lite' );
            case 'Layout': return __( 'Layout', 'drive-downloads-lite' );
            case 'Libraries': return __( 'Libraries', 'drive-downloads-lite' );
            case 'Library #%d': return __( 'Library #%d', 'drive-downloads-lite' );
            case 'Library details': return __( 'Library details', 'drive-downloads-lite' );
            case 'Library name': return __( 'Library name', 'drive-downloads-lite' );
            case 'Library not found.': return __( 'Library not found.', 'drive-downloads-lite' );
            case 'Library saved.': return __( 'Library saved.', 'drive-downloads-lite' );
            case 'List': return __( 'List', 'drive-downloads-lite' );

            case 'Loading Google Drive…': return __( 'Loading Google Drive…', 'drive-downloads-lite' );
            case 'Maximum 200 libraries per edition. Remove unused libraries first.': return __( 'Maximum 200 libraries per edition. Remove unused libraries first.', 'drive-downloads-lite' );
            case 'You can select up to 50 files or folders.': return __( 'You can select up to 50 files or folders.', 'drive-downloads-lite' );

            case 'My Drive': return __( 'My Drive', 'drive-downloads-lite' );

            case 'New library': return __( 'New library', 'drive-downloads-lite' );
            case 'Next page': return __( 'Next page', 'drive-downloads-lite' );
            case 'No matching files found.': return __( 'No matching files found.', 'drive-downloads-lite' );
            case 'No files found.': return __( 'No files found.', 'drive-downloads-lite' );
            case 'No libraries yet. Create your first library.': return __( 'No libraries yet. Create your first library.', 'drive-downloads-lite' );
            case 'No valid files or folders selected.': return __( 'No valid files or folders selected.', 'drive-downloads-lite' );
            case 'Open': return __( 'Open', 'drive-downloads-lite' );
            case 'Open folder': return __( 'Open folder', 'drive-downloads-lite' );

            case 'Public file libraries': return __( 'Public file libraries', 'drive-downloads-lite' );
            case 'Remove': return __( 'Remove', 'drive-downloads-lite' );
            case 'Save library': return __( 'Save library', 'drive-downloads-lite' );
            case 'Search': return __( 'Search', 'drive-downloads-lite' );
            case 'Search Drive': return __( 'Search Drive', 'drive-downloads-lite' );
            case 'Select a library': return __( 'Select a library', 'drive-downloads-lite' );
            case 'Select files again from the connected account.': return __( 'Select files again from the connected account.', 'drive-downloads-lite' );
            case 'Selected files and folders': return __( 'Selected files and folders', 'drive-downloads-lite' );
            case 'This library changed. Reload the editor before saving.': return __( 'This library changed. Reload the editor before saving.', 'drive-downloads-lite' );

            case 'Unlock more with Drive Downloads Pro': return __( 'Unlock more with Drive Downloads Pro', 'drive-downloads-lite' );
            case 'WordPress file libraries': return __( 'WordPress file libraries', 'drive-downloads-lite' );
            case 'Take your WordPress libraries further with Pro': return __( 'Take your WordPress libraries further with Pro', 'drive-downloads-lite' );
            case 'Create a better download experience with more control over access, content and design.': return __( 'Create a better download experience with more control over access, content and design.', 'drive-downloads-lite' );
            case 'Automatic libraries for posts and pages': return __( 'Automatic libraries for posts and pages', 'drive-downloads-lite' );
            case 'Elementor widget with advanced styling': return __( 'Elementor widget with advanced styling', 'drive-downloads-lite' );
            case 'Multiple Google Drive accounts per library': return __( 'Multiple Google Drive accounts per library', 'drive-downloads-lite' );
            case 'Protected downloads by user or role': return __( 'Protected downloads by user or role', 'drive-downloads-lite' );
            case 'Live folder browsing and eligible ZIP downloads': return __( 'Live folder browsing and eligible ZIP downloads', 'drive-downloads-lite' );
            case 'In-page previews of supported PDF, image, audio and video files': return __( 'In-page previews of supported PDF, image, audio and video files', 'drive-downloads-lite' );
            case 'Access limits and protected access activity': return __( 'Access limits and protected access activity', 'drive-downloads-lite' );
            case 'Custom visitor messages': return __( 'Custom visitor messages', 'drive-downloads-lite' );
            case 'Folder browsing, ZIP downloads, supported previews, access limits and activity are for protected libraries. File limits apply. Sharing permissions are managed in Google Drive.': return __( 'Folder browsing, ZIP downloads, supported previews, access limits and activity are for protected libraries. File limits apply. Sharing permissions are managed in Google Drive.', 'drive-downloads-lite' );
            default: return translate( $s, 'drive-downloads-lite' );
        }
    }
    private function strings( array $keys ) { $out = []; foreach ( $keys as $key ) { $out[$key] = $this->t( $key ); } return $out; }
    private function e( $s ) { return esc_html( $this->t( $s ) ); }
    private function pro_instance() { return class_exists( 'WC_Google_Drive_Folders' ) && defined( 'WCGDF_PLUGIN_FILE' ) && method_exists( 'WC_Google_Drive_Folders', 'ddpw_accounts' ) ? WC_Google_Drive_Folders::instance() : null; }
    private function configurable() { $p = $this->pro_instance(); return current_user_can( 'manage_options' ); }
    private function require_admin() { if ( ! $this->configurable() ) { wp_die( $this->e( 'Access denied.' ), '', [ 'response' => 403 ] ); } }
    private function provider() {
        $p = $this->pro_instance();
        if ( $p && $p->wcgdf_can_configure_pro() && $p->owns_product_editor() ) { return $p; }
        if ( class_exists( 'Drivdoli_Drive_Downloads_Lite' ) && method_exists( 'Drivdoli_Drive_Downloads_Lite', 'ddpw_accounts' ) && ! Drivdoli_Drive_Downloads_Lite::is_pro_editor_active() ) { return Drivdoli_Drive_Downloads_Lite::instance(); }
        return $p && $p->wcgdf_can_configure_pro() ? $p : null;
    }
    public function register() {
        load_plugin_textdomain( 'drive-downloads-lite', false, dirname( plugin_basename( $this->file ) ) . '/languages' );
        register_post_type( $this->type, [ 'public' => false, 'publicly_queryable' => false, 'show_ui' => false, 'show_in_rest' => false, 'exclude_from_search' => true, 'rewrite' => false, 'query_var' => false, 'supports' => [ 'title' ], 'capabilities' => array_fill_keys( [ 'edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts' ], 'manage_options' ), 'map_meta_cap' => false ] );
        wp_register_style( 'ddpw-libraries', plugin_dir_url( $this->file ) . 'assets/wordpress/libraries.css', [], '1.0.8' );
        wp_register_script( 'ddpw-lite-view', plugin_dir_url( $this->file ) . 'assets/wordpress/view.js', [], '1.0.4', true );
        add_shortcode( $this->shortcode, [ $this, 'shortcode' ] );
        $handle = 'ddpw-library-editor-' . $this->edition;
        $url = plugin_dir_url( $this->file ) . 'assets/wordpress/';
        wp_register_script( $handle, $url . 'block.js', [ 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor' ], '3.0.3', true );
        wp_register_style( $handle, $url . 'block-editor.css', [], '3.0.3' );
        $block_path = plugin_dir_path( $this->file ) . 'blocks/' . $this->edition;
        if ( ! is_readable( $block_path . '/block.json' ) ) { return; }
        register_block_type( $block_path, [
            'api_version' => $this->block_api_version(),
            'render_callback' => [ $this, 'render_block' ],
            'supports' => $this->block_supports(),
        ] );
    }
    private function records() { return get_posts( [ 'post_type' => $this->type, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'ID', 'order' => 'DESC', 'suppress_filters' => true ] ); }
    private function record( $id ) {
        if ( ! $id ) { return null; }
        $p = get_post( $id ); if ( ! $p || $p->post_type !== $this->type || 'publish' !== $p->post_status ) { return null; }
        $d = get_post_meta( $p->ID, '_ddpw_data', true ); return is_array( $d ) && isset( $d['items'], $d['name'], $d['access'] ) && is_array( $d['items'] ) ? $d : null;
    }
    public function choices() { $out = []; if ( ! current_user_can( 'edit_posts' ) ) { return $out; } foreach ( $this->records() as $p ) { $d = $this->record( $p->ID ); if ( $d && ( 'public' === $d['access'] || $this->configurable() ) ) { $out[(string)$p->ID] = $d['name']; } } return $out; }
    public function menu() {
        if ( ! $this->configurable() ) { return; }
        $p = $this->pro_instance();
        $parent = $this->pro() || ( $p && $p->owns_product_editor() ) || ! defined( 'DRIVDOLI_PLUGIN_FILE' ) ? 'wcgdf-dashboard' : 'drive-downloads-lite';
        add_submenu_page( $parent, $this->t( 'WordPress file libraries' ), $this->t( 'File libraries' ), 'manage_options', $this->slug, [ $this, 'page' ] );
    }
    private function assets( $admin = false ) {
        $url = plugin_dir_url( $this->file ) . 'assets/wordpress/';
        wp_enqueue_style( 'ddpw-libraries', $url . 'libraries.css', [], '3.0.3' );
        wp_enqueue_style( 'ddpw-file-icons', $url . 'file-icons.css', [ 'ddpw-libraries' ], '1.0.1' );
        if ( $admin ) { wp_enqueue_script( 'ddpw-admin', $url . 'admin.js', [], '3.0.3', true ); wp_localize_script( 'ddpw-admin', 'ddpwAdminStrings', $this->strings( ['Remove', 'Loading Google Drive…', 'Connect a Google account first.', 'Could not load files.', 'No files found.', 'Open', 'Add', 'Already selected.', 'You can select up to 50 files or folders.', 'Added to selection.', 'Changing the account clears the current selection. Continue?', 'Delete this library permanently? Embedded libraries will stop displaying.'] ) ); }
        else { wp_enqueue_script( 'ddpw-lite-view', $url . 'view.js', [], '1.0.4', true ); }
    }
    public function admin_assets() { if ( isset( $_GET['page'] ) && $_GET['page'] === $this->slug && $this->configurable() ) { $this->assets( true ); } }
    private function block_api_version() {
        return version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ? 3 : 2;
    }
    private function legacy_only() {
        $p = $this->pro_instance();
        return $p && $p->owns_product_editor();
    }
    private function block_supports() {
        return [ 'html' => false, 'align' => [ 'wide', 'full' ], 'inserter' => ! $this->legacy_only() ];
    }
    public function render_block( $attributes = [], $content = '', $block = null ) {
        $html = $this->shortcode( $attributes );
        if ( '' === $html ) { return ''; }
        return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
    }
    private function can_select_in_editor() {
        if ( current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || current_user_can( 'edit_products' ) || current_user_can( 'edit_theme_options' ) ) { return true; }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $type = $screen && ! empty( $screen->post_type ) ? get_post_type_object( $screen->post_type ) : null;
        return $type && ! empty( $type->cap->edit_posts ) && current_user_can( $type->cap->edit_posts );
    }
    /** Safe, bounded editor preview. Never return private file names, IDs, URLs or account data. */
    public function editor_library_data() {
        $out = [];
        if ( ! $this->can_select_in_editor() ) { return $out; }
        foreach ( $this->records() as $p ) {
            $d = $this->record( $p->ID );
            if ( ! $d || ( 'public' !== $d['access'] && ! $this->configurable() ) ) { continue; }
            $public = 'public' === $d['access'];
            $enabled = ! empty( $d['enabled'] );
            $row = [ 'name' => (string) $d['name'], 'enabled' => $enabled, 'protected' => ! $public ];
            if ( $public && $enabled ) {
                $row['layout'] = 'grid' === ( $d['layout'] ?? '' ) ? 'grid' : 'list';
                $row['color'] = sanitize_hex_color( $d['color'] ?? '' ) ?: '#2563eb';
                $row['label'] = (string) ( $d['label'] ?? $this->t( 'Download' ) );
                $row['showFilter'] = (bool) ( $d['show_filter'] ?? true );
                $row['items'] = [];
                foreach ( array_slice( $d['items'], 0, 4 ) as $item ) {
                    if ( ! is_array( $item ) || ! isset( $item['name'] ) ) { continue; }
                    $row['items'][] = [ 'name' => (string) $item['name'], 'folder' => self::FOLDER === ( $item['mimeType'] ?? '' ) ];
                }
                $row['remaining'] = max( 0, count( $d['items'] ) - 4 );
            }
            $out[(string) $p->ID] = $row;
        }
        return $out;
    }
    public function editor_assets() {
        if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'ddpw/' . $this->edition . '-library' ) ) { return; }
        $provider = $this;
        if ( $this->legacy_only() && class_exists( 'DDPW_Libraries', false ) ) {
            $pro = DDPW_Libraries::instance( 'pro' );
            if ( $pro && method_exists( $pro, 'editor_library_data' ) ) { $provider = $pro; }
        }
        $handle = 'ddpw-library-editor-' . $this->edition;
        $config = [
            'edition' => $this->edition,
            'apiVersion' => $this->block_api_version(),
            'supports' => $this->block_supports(),
            'libraries' => $provider->editor_library_data(),
            'strings' => $this->strings( ['Library is disabled.', 'Library unavailable or inaccessible.', 'Protected library — access rules apply on the published page.', 'Preview — download buttons are inactive in the editor.', '%d more items', 'No libraries available.', 'Select a library', 'Library #%d', 'File library', 'File', 'Folder', 'Download', 'Open folder', 'No files found.', 'Create and manage libraries in Downloads Lite > File libraries. Visitors open files and folders in Google Drive.', 'Filter files'] ),
            'title' => $this->t( $this->pro() ? 'Drive library (Pro)' : 'Drive library (Lite)' ),
            'note' => $this->t( 'Create and manage libraries in the Downloads menu. Access rules are enforced on the published page.' ),
        ];
        wp_enqueue_script( $handle );
        wp_add_inline_script( $handle, 'window.ddpwLibraryBlocks=window.ddpwLibraryBlocks||{};window.ddpwLibraryBlocks[' . wp_json_encode( $this->edition ) . ']=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }
    private function field( $name, $default = '' ) { return isset( $_POST[$name] ) && is_string( $_POST[$name] ) ? wp_unslash( $_POST[$name] ) : $default; }
    private static function valid_id( $s ) { return is_string( $s ) && (bool) preg_match( '/^[A-Za-z0-9_-]{1,200}$/D', $s ); }
    private function clean_item( $r ) {
        if ( ! is_array( $r ) || ! self::valid_id( $r['id'] ?? null ) || 'root' === $r['id'] || self::SHORTCUT === ( $r['mimeType'] ?? '' ) ) { return null; }
        return [ 'id' => $r['id'], 'name' => wp_html_excerpt( sanitize_text_field( is_string( $r['name'] ?? null ) ? $r['name'] : 'File' ), 250 ), 'mimeType' => substr( sanitize_text_field( is_string( $r['mimeType'] ?? null ) ? $r['mimeType'] : '' ), 0, 150 ), 'resourceKey' => self::valid_id( $r['resourceKey'] ?? null ) ? $r['resourceKey'] : '', 'size' => is_numeric( $r['size'] ?? null ) ? max( 0, (float) $r['size'] ) : 0 ];
    }
    private function defaults() { return [ 'name'=>'', 'account'=>'default', 'items'=>[], 'access'=>'public', 'roles'=>[], 'users'=>[], 'limit'=>0, 'dynamic'=>false, 'preview'=>false, 'layout'=>'list', 'color'=>'#2563eb', 'label'=>_x( 'Download', 'File library button', 'drive-downloads-lite' ), 'enabled'=>true, 'show_filter'=>true, 'public_confirmation'=>'' ]; }
    /** Bind public-sharing acknowledgement to the selected account and actual links. */
    private function public_confirmation_scope( array $d ) {
        if ( 'public' !== ( $d['access'] ?? '' ) || empty( $d['items'] ) || ! is_array( $d['items'] ) || empty( $d['account'] ) ) { return ''; }
        $links = [];
        foreach ( $d['items'] as $item ) {
            if ( ! is_array( $item ) || ! self::valid_id( $item['id'] ?? null ) ) { return ''; }
            $links[$item['id']] = [ (string) ( $item['mimeType'] ?? '' ), (string) ( $item['resourceKey'] ?? '' ) ];
        }
        ksort( $links, SORT_STRING );
        return hash( 'sha256', serialize( [ (string) $d['account'], $links ] ) );
    }
    private function confirmed_public_scope( array $d ) {
        $scope = $this->public_confirmation_scope( $d );
        $saved = $d['public_confirmation'] ?? '';
        return '' !== $scope && is_string( $saved ) && hash_equals( $scope, $saved ) ? $scope : '';
    }
    private function accept_public_confirmation( array $d, $old, $submitted ) {
        if ( 'public' !== $d['access'] ) { return ''; }
        $scope = $this->public_confirmation_scope( $d );
        $previous = is_array( $old ) ? $this->confirmed_public_scope( $old ) : '';
        // A previously checked box can acknowledge only the unchanged saved scope.
        // A fresh explicit check submits 1; a private library never retains acknowledgement.
        if ( '' !== $scope && ( '1' === $submitted || ( '' !== $previous && hash_equals( $previous, $submitted ) && hash_equals( $scope, $previous ) ) ) ) { return $scope; }
        return '';
    }
    public function save() {
        $this->require_admin(); if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( $this->e( 'Access denied.' ), '', [ 'response'=>405 ] ); } check_admin_referer( $this->slug . '_save' );
        $id = absint( $this->field( 'id' ) ); $old = $id ? $this->record( $id ) : null;
        if ( $id && ! $old ) { wp_die( $this->e( 'Library not found.' ), '', [ 'response'=>404 ] ); }
        if ( $old && ! hash_equals(hash('sha256',serialize($old)),$this->field('revision')) ) { wp_die($this->e('This library changed. Reload the editor before saving.'),'',['response'=>409]); }
        if ( 'delete' === $this->field( 'operation' ) ) { if ( ! $id || ! wp_delete_post( $id, true ) ) { wp_die( $this->e( 'Could not delete library.' ) ); } wp_safe_redirect( admin_url( 'admin.php?page=' . $this->slug ) ); exit; }
        if ( $old && 'public' !== $old['access'] ) { wp_die( $this->e( 'Access denied.' ), '', [ 'response'=>403 ] ); }
        $d = $this->defaults(); $d['name'] = wp_html_excerpt( sanitize_text_field( $this->field( 'name' ) ), 180 ); $d['account'] = sanitize_key( $this->field( 'account' ) );
        $provider = $this->provider(); $accounts = $provider ? $provider->ddpw_accounts() : [];
        $submitted_items = $this->field( 'items' );
        $raw = strlen( $submitted_items ) <= 262144 ? json_decode( $submitted_items, true, 8 ) : null;
        if ( ! $d['name'] || ! is_array( $raw ) || ! count( $raw ) || count( $raw ) > 50 || ( ! isset( $accounts[$d['account']] ) && ( ! $old || $old['account'] !== $d['account'] || $raw != $old['items'] ) ) ) { wp_die( $this->e( 'Choose a connected account, enter a library name and select 1–50 files or folders.' ), '', [ 'response'=>400 ] ); }
        $seen = []; $previous = $old && $old['account'] === $d['account'] ? array_column( $old['items'], null, 'id' ) : [];
        foreach ( $raw as $r ) { $item = $this->clean_item( $r ); if ( ! $item || isset( $seen[$item['id']] ) ) { continue; }
            $unchanged = isset($previous[$item['id']]) && $previous[$item['id']] == $item;
            if ( ! $unchanged && ( ! is_string($r['proof']??null) || ! hash_equals($this->selection_proof($d['account'],$item),$r['proof']) ) ) { wp_die($this->e('Select files again from the connected account.'),'',['response'=>400]); }
            $seen[$item['id']] = true; $d['items'][] = $item;
        }
        if ( ! $d['items'] ) { wp_die( $this->e( 'No valid files or folders selected.' ) ); }
        $d['layout'] = 'grid' === $this->field( 'layout' ) ? 'grid' : 'list'; $d['color'] = sanitize_hex_color( $this->field( 'color' ) ) ?: '#2271b1'; $d['label'] = wp_html_excerpt( sanitize_text_field( $this->field( 'label' ) ), 50 ) ?: _x( 'Download', 'File library button', 'drive-downloads-lite' ); $d['enabled'] = '1' === $this->field( 'enabled' );
        $d['show_filter'] = '1' === $this->field( 'show_filter', ( $old['show_filter'] ?? true ) ? '1' : '0' );
        $d['public_confirmation'] = $this->accept_public_confirmation( $d, $old, $this->field( 'confirm_public' ) );
        if ( 'public' === $d['access'] && '' === $d['public_confirmation'] ) { wp_die( $this->e( 'Confirm that the selected links may be shared publicly.' ), '', [ 'response'=>400 ] ); }
        if ( ! $id && count($this->records()) >= 200 ) { wp_die($this->e('Maximum 200 libraries per edition. Remove unused libraries first.')); }
        $creating = ! $id;
        if ( $creating ) { $id = wp_insert_post( [ 'post_type'=>$this->type,'post_status'=>'publish','post_title'=>$d['name'] ], true ); if ( is_wp_error( $id ) || ! $id ) { wp_die( $this->e( 'Could not create library.' ) ); } }
        $saved = update_post_meta( $id, '_ddpw_data', wp_slash( $d ) );
        if ( ! $saved && $this->record( $id ) !== $d ) {
            if ( $creating ) { wp_delete_post( $id, true ); }
            wp_die( $this->e( 'Could not save library.' ) );
        }
        wp_safe_redirect( add_query_arg( [ 'page'=>$this->slug, 'edit'=>$id, 'saved'=>1 ], admin_url( 'admin.php' ) ) ); exit;
    }
    public function page() {
        $this->require_admin(); $id = isset( $_GET['edit'] ) && is_scalar( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; $d = $id ? $this->record( $id ) : $this->defaults(); if ( ! $d ) { wp_die( $this->e( 'Library not found.' ) ); }
        $revision = $id ? hash('sha256',serialize($d)) : ''; $d = array_merge( $this->defaults(), $d ); $provider = $this->provider(); $accounts = $provider instanceof Drivdoli_Drive_Downloads_Lite ? $provider->ddpw_accounts( true ) : ( $provider ? $provider->ddpw_accounts() : [] ); $connected_accounts = $accounts; if ( $id && ! isset( $accounts[$d['account']] ) ) { $accounts[$d['account']] = $d['account'] . ' (' . $this->t( 'Disconnected' ) . ')'; }
        $missing_accounts = (bool) array_diff_key( $accounts, $connected_accounts );
        $public_confirmation = $this->confirmed_public_scope( $d );
        echo '<div class="wrap ddpw-admin ddpw-edition-' . esc_attr( $this->edition ) . '"><header class="ddpw-hero"><div><p class="ddpw-eyebrow">' . esc_html( $this->pro() ? 'Drive Downloads Pro' : 'Drive Downloads Lite' ) . '</p><h1>' . $this->e( 'WordPress file libraries' ) . '</h1><p>' . $this->e( 'Create reusable Google Drive file libraries for pages and posts using blocks or shortcodes.' ) . '</p></div><span class="ddpw-hero-icon" aria-hidden="true"></span></header>';
        $pro_plugin = $this->pro_instance();
        if ( ( ! $pro_plugin || ! $pro_plugin->wcgdf_can_configure_pro() ) ) {
            echo '<section class="ddpw-upgrade"><div class="ddpw-upgrade-header"><div class="ddpw-upgrade-copy"><h2>' . $this->e( 'Take your WordPress libraries further with Pro' ) . '</h2><p>' . $this->e( 'Create a better download experience with more control over access, content and design.' ) . '</p></div><a class="button button-primary" href="' . esc_url( 'https://drivedownloadspro.com/' ) . '" target="_blank" rel="noopener noreferrer">' . $this->e( 'Explore Pro features' ) . '</a></div><ul class="ddpw-upgrade-features">';
            foreach ( ['Automatic libraries for posts and pages', 'Elementor widget with advanced styling', 'Multiple Google Drive accounts per library', 'Protected downloads by user or role', 'Live folder browsing and eligible ZIP downloads', 'In-page previews of supported PDF, image, audio and video files', 'Access limits and protected access activity', 'Custom visitor messages'] as $feature ) {
                echo '<li><svg class="ddpw-upgrade-check" aria-hidden="true" focusable="false" viewBox="0 0 20 20" width="20" height="20" fill="none"><circle cx="10" cy="10" r="9" fill="currentColor" opacity=".12"/><path d="m6 10 2.5 2.5L14 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg><span>' . $this->e( $feature ) . '</span></li>';
            }
            echo '</ul><p class="ddpw-upgrade-note description">' . $this->e( 'Folder browsing, ZIP downloads, supported previews, access limits and activity are for protected libraries. File limits apply. Sharing permissions are managed in Google Drive.' ) . '</p></section>';
        }
        if ( isset( $_GET['saved'] ) ) { echo '<div class="notice notice-success inline"><p>' . $this->e( 'Library saved.' ) . '</p></div>'; }
        echo '<div class="ddpw-admin-grid"><section class="ddpw-panel ddpw-sidebar"><div class="ddpw-panel-header"><h2>' . $this->e( 'Libraries' ) . '</h2><a class="button ddpw-new" href="' . esc_url( admin_url( 'admin.php?page=' . $this->slug ) ) . '">' . $this->e( 'New library' ) . '</a></div><ul class="ddpw-list">';
         $libraries = $this->records(); if ( ! $libraries ) { echo '<li class="ddpw-list-empty">' . $this->e( 'No libraries yet. Create your first library.' ) . '</li>'; } foreach ( $libraries as $p ) { $r = $this->record( $p->ID ); if ( ! $r ) { continue; } echo '<li' . ( $id === (int) $p->ID ? ' class="is-current"' : '' ) . '><a ' . ( $id === (int) $p->ID ? 'aria-current="page" ' : '' ) . 'href="' . esc_url( add_query_arg( [ 'page'=>$this->slug,'edit'=>$p->ID ], admin_url( 'admin.php' ) ) ) . '">' . esc_html( $r['name'] ) . '</a><br><code>[' . esc_html( $this->shortcode ) . ' id="' . (int)$p->ID . '"]</code></li>'; }
        echo '</ul></section><section class="ddpw-panel ddpw-editor"><h2 class="ddpw-editor-title">' . $this->e( $id ? 'Edit library' : 'New library' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ddpw-form" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-action="' . esc_attr( $this->slug . '_browse' ) . '" data-nonce="' . esc_attr( wp_create_nonce( $this->slug . '_browse' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $this->slug . '_save' ) . '"><input type="hidden" name="id" value="' . $id . '">'; wp_nonce_field( $this->slug . '_save' ); echo '<input type="hidden" name="revision" value="' . esc_attr($revision) . '">';
        echo '<section class="ddpw-section"><h3>' . $this->e( 'Library details' ) . '</h3><div class="ddpw-field-grid"><label>' . $this->e( 'Library name' ) . '<input name="name" required maxlength="180" type="text" value="' . esc_attr( $d['name'] ) . '"></label><label>' . $this->e( 'Google Drive account' ) . '<select name="account" required' . ( ! $accounts ? ' disabled' : '' ) . '>'; if ( ! $accounts ) { echo '<option value="">' . esc_html__( 'No connected accounts', 'drive-downloads-lite' ) . '</option>'; } foreach ( $accounts as $key=>$label ) { echo '<option value="' . esc_attr( $key ) . '" data-connected="' . ( isset( $connected_accounts[$key] ) ? '1' : '0' ) . '" ' . selected( $key, $d['account'], false ) . '>' . esc_html( $label ) . '</option>'; } echo '</select></label></div>';
        if ( ! $connected_accounts || $missing_accounts ) {
            $settings_page = $provider instanceof WC_Google_Drive_Folders ? 'wcgdf-connections' : 'drive-downloads-lite';
            echo '<div class="ddpw-account-notice" role="status"><span class="dashicons dashicons-warning" aria-hidden="true"></span><div><p>' . ( ! $connected_accounts ? esc_html__( 'Connect a Google account to select files and folders.', 'drive-downloads-lite' ) : esc_html__( 'One or more saved accounts are disconnected. Reconnect them to browse their files.', 'drive-downloads-lite' ) ) . '</p><a href="' . esc_url( admin_url( 'admin.php?page=' . $settings_page ) ) . '">' . esc_html__( 'Open Google account settings', 'drive-downloads-lite' ) . '</a></div></div>';
        }
        echo '</section><section class="ddpw-section"><h3>' . $this->e( 'Google Drive files' ) . '</h3><input type="hidden" name="items" value="' . esc_attr( wp_json_encode( $d['items'] ) ) . '"><div class="ddpw-browser"><div class="ddpw-toolbar"><button type="button" class="button ddpw-root">' . $this->e( 'My Drive' ) . '</button><button type="button" class="button ddpw-back">' . $this->e( 'Back' ) . '</button><input type="search" class="ddpw-search" aria-label="' . esc_attr( $this->t( 'Search Drive' ) ) . '" placeholder="' . esc_attr( $this->t( 'Search Drive' ) ) . '"><button type="button" class="button ddpw-find">' . $this->e( 'Search' ) . '</button></div><p class="ddpw-browser-status" role="status"></p><div class="ddpw-results"></div><button type="button" class="button ddpw-next" hidden>' . $this->e( 'Next page' ) . '</button></div><h4>' . $this->e( 'Selected files and folders' ) . '</h4><div class="ddpw-selected"></div></section>';
        echo '<section class="ddpw-section ddpw-access-section"><h3>' . $this->e( 'Access and delivery' ) . '</h3><label class="ddpw-check ddpw-public"' . ( 'public' === $d['access'] ? '' : ' hidden' ) . '><span class="ddpw-toggle-control"><input type="checkbox" name="confirm_public" value="' . esc_attr( $public_confirmation ?: '1' ) . '"' . checked( '' !== $public_confirmation, true, false ) . ( 'public' === $d['access'] ? ' required' : ' disabled' ) . '><span aria-hidden="true"></span></span><span class="ddpw-toggle-copy">' . $this->e( 'I confirm these links may be public. Google Drive sharing must already allow visitors to open them.' ) . '</span></label></section><section class="ddpw-section"><h3>' . $this->e( 'Appearance' ) . '</h3><div class="ddpw-field-grid ddpw-appearance-grid"><label>' . $this->e( 'Layout' ) . '<select name="layout"><option value="list" ' . selected( $d['layout'], 'list', false ) . '>' . $this->e( 'List' ) . '</option><option value="grid" ' . selected( $d['layout'], 'grid', false ) . '>' . $this->e( 'Grid' ) . '</option></select></label><label>' . $this->e( 'Accent color' ) . '<input type="color" name="color" value="' . esc_attr( $d['color'] ) . '"></label><label>' . $this->e( 'Download button label' ) . '<input name="label" value="' . esc_attr( $d['label'] ) . '" maxlength="50"></label></div><input type="hidden" name="show_filter" value="0"><label class="ddpw-check ddpw-enable"><span class="ddpw-toggle-control"><input type="checkbox" name="show_filter" value="1" ' . checked( $d['show_filter'], true, false ) . '><span aria-hidden="true"></span></span><span class="ddpw-toggle-copy">' . $this->e( 'Show file filter' ) . '<br><small>' . $this->e( 'Allow visitors to filter files by name.' ) . '</small></span></label><label class="ddpw-check ddpw-enable"><span class="ddpw-toggle-control"><input type="checkbox" name="enabled" value="1" ' . checked( $d['enabled'], true, false ) . '><span aria-hidden="true"></span></span><span class="ddpw-toggle-copy">' . $this->e( 'Enable library' ) . '</span></label></section><div class="ddpw-save-actions"><button class="button button-primary" name="operation" value="save"' . ( ! $id && ! $connected_accounts ? ' disabled' : '' ) . '>' . $this->e( 'Save library' ) . '</button></div></form>';
        if ( $id ) { echo '<form method="post" class="ddpw-delete" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $this->slug . '_save' ) . '"><input type="hidden" name="id" value="' . $id . '">'; wp_nonce_field( $this->slug . '_save' ); echo '<input type="hidden" name="revision" value="' . esc_attr($revision) . '">'; echo '<button class="button" name="operation" value="delete">' . $this->e( 'Delete library' ) . '</button></form>'; }
        echo '</section></div>'; echo '</div>';
    }
    private function google( $token, $path, array $args, $id = '', $key = '' ) {
        if ( is_wp_error( $token ) || ! is_string( $token ) || ! $token ) { return new WP_Error( 'ddpw_google', $this->t('Google Drive account unavailable.') ); }
        $headers = [ 'Authorization'=>'Bearer ' . $token ]; if ( self::valid_id( $id ) && self::valid_id( $key ) ) { $headers['X-Goog-Drive-Resource-Keys'] = $id . '/' . $key; }
        $r = wp_remote_get( add_query_arg( $args, 'https://www.googleapis.com/drive/v3/' . $path ), [ 'headers'=>$headers, 'sslverify'=>true, 'redirection'=>0, 'timeout'=>15, 'limit_response_size'=>2097152 ] );
        if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { return new WP_Error( 'ddpw_google', $this->t('Google Drive could not return the files.') ); }
        $body = json_decode( wp_remote_retrieve_body( $r ), true ); return is_array( $body ) && empty( $body['error'] ) ? $body : new WP_Error( 'ddpw_google', $this->t('Invalid Google Drive response.') );
    }
    private function listing( $token, $parent, $key = '', $page = '', $search = '' ) {
        if ( ! self::valid_id( $parent ) ) { return new WP_Error( 'ddpw_folder', $this->t('Invalid folder.') ); }
        $q = 'trashed = false and mimeType != \'' . self::SHORTCUT . '\'';
        if ( '' !== $search ) { $q .= " and name contains '" . str_replace( [ '\\', "'" ], [ '\\\\', "\\'" ], $search ) . "'"; } else { $q .= " and '" . $parent . "' in parents"; }
        $args = [ 'q'=>$q,'fields'=>'nextPageToken,files(id,name,mimeType,resourceKey,size)','pageSize'=>50,'orderBy'=>'folder,name','spaces'=>'drive','supportsAllDrives'=>'true','includeItemsFromAllDrives'=>'true' ]; if ( $page ) { $args['pageToken']=$page; }
        $r = $this->google( $token, 'files', $args, $parent, $key ); if ( is_wp_error( $r ) ) { return $r; }
        if ( ! isset( $r['files'] ) || ! is_array( $r['files'] ) ) { return new WP_Error( 'ddpw_google', $this->t('Invalid Google Drive response.') ); }
        return [ 'files'=>array_values( array_filter( array_map( [ $this, 'clean_item' ], $r['files'] ) ) ), 'next'=>is_string( $r['nextPageToken'] ?? null ) ? $r['nextPageToken'] : '' ];
    }
    public function browse() {
        if ( ! $this->configurable() ) { wp_send_json_error( $this->t('Access denied.'), 403 ); } if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_send_json_error( $this->t('Access denied.'), 405 ); } check_ajax_referer( $this->slug . '_browse', 'nonce' );
        $p = $this->provider(); if ( ! $p ) { wp_send_json_error( $this->t('Connect Google Drive first.'), 400 ); }
        $account = sanitize_key( $this->field( 'account' ) ); if ( ! isset( $p->ddpw_accounts()[$account] ) ) { wp_send_json_error( $this->t('Account unavailable.'), 400 ); }
        $r = $this->listing( $p->ddpw_token( $account ), $this->field( 'folder', 'root' ), $this->field( 'key' ), substr( $this->field( 'page_token' ), 0, 2000 ), substr( sanitize_text_field( $this->field( 'search' ) ), 0, 100 ) );
        if ( is_wp_error( $r ) ) { wp_send_json_error( $r->get_error_message(), 502 ); } foreach ($r['files'] as &$item) { $item['proof']=$this->selection_proof($account,$item); } unset($item); wp_send_json_success( $r );
    }
    private function public_url( $r ) { $url = self::FOLDER === $r['mimeType'] ? 'https://drive.google.com/drive/folders/' . rawurlencode( $r['id'] ) : 'https://drive.google.com/open?id=' . rawurlencode( $r['id'] ); return $r['resourceKey'] ? add_query_arg( 'resourcekey', $r['resourceKey'], $url ) : $url; }
    public function shortcode( $atts = [] ) {
        $id = absint( $atts['id'] ?? 0 ); $d = $this->record($id); if (!$d || empty($d['enabled']) || 'public' !== $d['access']) { return ''; } $this->assets();
        return $this->markup($d);
    }
    private function selection_proof($account,$item) { return $this->signature(wp_json_encode(['selection',$this->edition,$account,$item])); }
    private function signature( $data ) { return hash_hmac( 'sha256', $data, wp_salt( 'auth' ) . wp_get_session_token() ); }
    /** Presentation only: use trusted, fixed icon classes; never change file access or delivery. */
    private function file_icon_class( array $item ) {
        $mime = strtolower( trim( explode( ';', (string) ( $item['mimeType'] ?? '' ), 2 )[0] ) );
        if ( self::FOLDER === $mime ) { return ' is-folder'; }
        $types = [
            'pdf' => ['application/pdf'],
            'document' => ['application/vnd.google-apps.document', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.wordprocessingml.template', 'application/vnd.ms-word.document.macroenabled.12', 'application/vnd.ms-word.template.macroenabled.12', 'application/vnd.oasis.opendocument.text', 'application/vnd.oasis.opendocument.text-template', 'application/rtf', 'text/rtf'],
            'spreadsheet' => ['application/vnd.google-apps.spreadsheet', 'application/vnd.google-apps.form', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.openxmlformats-officedocument.spreadsheetml.template', 'application/vnd.ms-excel.sheet.macroenabled.12', 'application/vnd.ms-excel.sheet.binary.macroenabled.12', 'application/vnd.ms-excel.template.macroenabled.12', 'application/vnd.oasis.opendocument.spreadsheet', 'application/vnd.oasis.opendocument.spreadsheet-template', 'text/csv', 'text/tab-separated-values', 'application/csv'],
            'presentation' => ['application/vnd.google-apps.presentation', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.openxmlformats-officedocument.presentationml.slideshow', 'application/vnd.openxmlformats-officedocument.presentationml.template', 'application/vnd.ms-powerpoint.presentation.macroenabled.12', 'application/vnd.ms-powerpoint.slideshow.macroenabled.12', 'application/vnd.ms-powerpoint.template.macroenabled.12', 'application/vnd.oasis.opendocument.presentation', 'application/vnd.oasis.opendocument.presentation-template'],
            'archive' => ['application/zip', 'application/x-zip-compressed', 'application/x-zip', 'application/vnd.rar', 'application/x-rar', 'application/x-rar-compressed', 'application/x-7z-compressed', 'application/x-tar', 'application/gzip', 'application/x-gzip', 'application/x-bzip', 'application/x-bzip2', 'application/x-xz', 'application/zstd'],
            'image' => ['application/vnd.google-apps.drawing', 'application/photoshop', 'application/x-photoshop', 'application/vnd.adobe.photoshop'],
            'audio' => ['application/ogg', 'application/x-flac'],
            'video' => ['application/mp4', 'application/x-matroska'],
            'code' => ['application/json', 'application/ld+json', 'application/xml', 'text/xml', 'application/javascript', 'text/javascript', 'application/x-javascript', 'text/html', 'text/css', 'application/x-httpd-php', 'application/x-sh', 'application/x-python-code', 'application/sql', 'application/yaml', 'text/yaml', 'application/x-yaml'],
            'ebook' => ['application/epub+zip', 'application/x-mobipocket-ebook', 'application/vnd.amazon.ebook'],
            'font' => ['application/font-woff', 'application/font-woff2', 'application/x-font-ttf', 'application/x-font-opentype', 'application/vnd.ms-fontobject'],
        ];
        foreach ( $types as $type => $mimes ) { if ( in_array( $mime, $mimes, true ) ) { return ' is-' . $type; } }
        foreach ( ['image', 'audio', 'video', 'font'] as $type ) { if ( 0 === strpos( $mime, $type . '/' ) ) { return ' is-' . $type; } }
        // Only use the extension when the MIME is missing, generic or plain text.
        // Never reinterpret a Google-native type or a known binary type based on its name.
        if ( in_array( $mime, ['', 'application/octet-stream', 'binary/octet-stream', 'application/unknown', 'application/x-unknown', 'text/plain'], true ) ) {
            $ext = strtolower( pathinfo( (string) ( $item['name'] ?? '' ), PATHINFO_EXTENSION ) );
            $extensions = [
                'pdf' => ['pdf'],
                'document' => ['doc','docx','docm','dot','dotx','dotm','odt','ott','rtf','pages'],
                'spreadsheet' => ['xls','xlsx','xlsm','xlsb','xlt','xltx','xltm','ods','ots','csv','tsv','numbers'],
                'presentation' => ['ppt','pptx','pptm','pps','ppsx','ppsm','pot','potx','potm','odp','otp','key'],
                'archive' => ['zip','rar','7z','tar','gz','tgz','bz2','tbz','tbz2','xz','txz','zst','zipx'],
                'image' => ['jpg','jpeg','png','gif','webp','svg','bmp','ico','tif','tiff','avif','heic','heif','psd','ai','eps','raw','dng'],
                'audio' => ['mp3','wav','ogg','oga','opus','flac','aac','m4a','aiff','wma','mid','midi'],
                'video' => ['mp4','m4v','mov','mkv','avi','webm','mpeg','mpg','wmv','flv','3gp','ogv','ts'],
                'code' => ['html','htm','css','scss','sass','less','js','mjs','cjs','jsx','tsx','json','xml','php','py','rb','sh','bash','sql','yaml','yml','ini','toml','java','c','cpp','h','hpp','cs','go','rs','swift'],
                'ebook' => ['epub','mobi','azw','azw3','fb2'],
                'font' => ['ttf','otf','woff','woff2','eot'],
            ];
            foreach ( $extensions as $type => $list ) {
                if ( 'text/plain' === $mime && ! in_array( $type, ['code','spreadsheet'], true ) ) { continue; }
                if ( in_array( $ext, $list, true ) ) { return ' is-' . $type; }
            }
        }
        return '';
    }
    private function markup($d) {
        $html='<div class="ddpw-library" style="--ddpw-accent:'.esc_attr(sanitize_hex_color($d['color'])?:'#2271b1').'"><div class="ddpw-heading"><strong>'.esc_html($d['name']).'</strong></div>';
        if ( ! empty( $d['items'] ) && ( $d['show_filter'] ?? true ) ) { $html .= '<input type="search" class="ddpw-filter" placeholder="'.esc_attr($this->t('Filter files')).'" aria-label="'.esc_attr($this->t('Filter files')).'">'; }
        $html .= '<div class="ddpw-files ddpw-'.esc_attr($d['layout']).'">';
        foreach($d['items'] as $r){$folder=self::FOLDER===$r['mimeType'];$html.='<div class="ddpw-item"><span class="ddpw-file-icon'.esc_attr($this->file_icon_class($r)).'" aria-hidden="true"></span><div class="ddpw-file-info"><strong>'.esc_html($r['name']).'</strong><small>'.esc_html($folder?$this->t('Folder'):($r['size']?size_format($r['size'],1):$this->t('File'))).'</small></div><div class="ddpw-actions"><a class="ddpw-button" target="_blank" rel="noopener noreferrer" href="'.esc_url($this->public_url($r)).'">'.esc_html($folder?$this->t('Open folder'):$d['label']).'</a></div></div>';}
        $html .= '</div>';
        if ( empty( $d['items'] ) ) { $html .= '<p class="ddpw-empty">' . $this->e( 'No files found.' ) . '</p>'; }
        elseif ( $d['show_filter'] ?? true ) { $html .= '<p class="ddpw-empty ddpw-filter-empty" role="status" hidden>' . $this->e( 'No matching files found.' ) . '</p>'; }
        return $html . '</div>';
    }
}
}
