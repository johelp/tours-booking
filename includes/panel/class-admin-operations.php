<?php
namespace TourFlow\Panel;

defined('ABSPATH') || exit;

/** Site administration uses the WordPress session, never the manager cookie. */
final class AdminOperations {
    public static function active(): bool {
        return is_admin() && !is_network_admin() && !wp_doing_ajax() && current_user_can('manage_options');
    }

    public static function register(): void {
        if (!self::active()) return;
        $extensions=ManagerPanel::extensions();
        $lang=str_starts_with(get_user_locale(),'en')?'en':'es';
        $pages=[
            'rapido'=>['label'=>'Panel rápido','render'=>static function()use($lang){
                echo Operations::cards();
                QuickSection::render(ManagerPanel::url('rapido'),$lang);
            }],
        ] + $extensions + [
            'modulos'=>['label'=>'Módulos del gestor','render'=>static function()use($lang,$extensions){
                ManagerModules::render($lang,$extensions);
            }],
        ];
        foreach ($pages as $slug=>$section) {
            if ($slug!=='modulos' && !ManagerModules::enabled($slug)) continue;
            $guard=static function()use($slug){
                if (!self::active() || ($slug!=='modulos' && !ManagerModules::enabled($slug))) {
                    wp_die('Acceso restringido.', '', ['response'=>403]);
                }
            };
            // Process forms before admin-header.php so redirects and uploads work.
            $screen=new \stdClass();
            $hook=add_submenu_page('amir-booking',esc_html($section['label']),esc_html($section['label']),
                'manage_options',$slug,static function()use($guard,$screen){
                    $guard();
                    echo '<div class="wrap tf-admin-ops">'.($screen->html??'').'</div>';
                });
            if (!$hook) continue;
            add_action('load-'.$hook,static function()use($guard,$screen,$section){
                $guard();
                wp_enqueue_style('tf-admin-operations',plugins_url('assets/css/admin-operations.css',AMIR_PLUGIN_FILE),[],AMIR_VERSION);
                ob_start();
                try {
                    call_user_func($section['render']);
                    $screen->html=ob_get_contents();
                } finally {
                    ob_end_clean();
                }
            });
        }
    }
}
