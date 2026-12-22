<?php
namespace AmirBooking\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Andamiaje común de Configuración y Personalización: estilos, selector entre
 * las dos pantallas, pestañas y barra de guardado.
 *
 * Las pestañas solo muestran u ocultan secciones marcadas con
 * `data-ab-panel="<pestaña>"`; los campos siguen en el mismo formulario, así
 * que cambiar de pestaña no pierde lo escrito y guardar envía todo. Sin
 * JavaScript las pestañas son enlaces normales (?tab=…).
 */
class SettingsUi {

    /**
     * Pestaña activa: la pedida en la URL si existe, si no la primera.
     *
     * @param array<string,string> $tabs     id => etiqueta
     * @param string               $fallback pestaña a usar cuando la URL no pide ninguna
     */
    public static function active_tab( array $tabs, string $fallback = '' ): string {
        $requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $fallback;
        return isset( $tabs[ $requested ] ) ? $requested : (string) array_key_first( $tabs );
    }

    public static function styles(): void {
        ?>
        <style>
        .ab-admin-wrap{max-width:860px}
        .ab-settings-section{background:#fff;border:1px solid #e1f5ee;border-radius:10px;padding:20px 22px;margin-bottom:20px}
        .ab-settings-section h3{font-size:15px;font-weight:700;color:#1D9E75;margin:0 0 16px;padding-bottom:10px;border-bottom:1px solid #e1f5ee}
        .ab-field{margin-bottom:14px}
        .ab-field label{display:block;font-size:13px;font-weight:600;color:#1a2e24;margin-bottom:5px}
        .ab-field input,.ab-field select,.ab-field textarea{border:1px solid #c3d9d0;border-radius:6px;padding:8px 11px;font-size:13px;width:100%;max-width:420px;box-sizing:border-box;font-family:inherit}
        .ab-field textarea.ab-wide{max-width:none;resize:vertical}
        .ab-field input[type=checkbox],.ab-field input[type=radio]{width:auto;padding:0}
        .ab-field input:focus,.ab-field select:focus,.ab-field textarea:focus{outline:none;border-color:#1D9E75;box-shadow:0 0 0 2px rgba(29,158,117,.15)}
        .ab-hint{font-size:12px;color:#5a7068;margin-top:4px;line-height:1.5}
        .ab-field-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
        .ab-screens{display:flex;gap:10px;margin:12px 0 18px}
        .ab-screens a{flex:1;display:block;background:#fff;border:1px solid #c3d9d0;border-radius:10px;padding:12px 16px;text-decoration:none;color:#1a2e24}
        .ab-screens a strong{display:block;font-size:14px;margin-bottom:2px}
        .ab-screens a span{font-size:12px;color:#5a7068}
        .ab-screens a[aria-current=page]{border-color:#1D9E75;box-shadow:inset 0 0 0 1px #1D9E75;background:#f0faf6}
        .ab-screens a:focus-visible,.ab-tabs a:focus-visible{outline:2px solid #1D9E75;outline-offset:2px}
        .ab-tabs.nav-tab-wrapper{margin:0 0 20px;padding-top:0;display:flex;flex-wrap:wrap;row-gap:6px}
        .ab-tabs .nav-tab{margin-left:0;margin-right:6px}
        .ab-savebar{position:sticky;bottom:0;z-index:5;display:flex;align-items:center;gap:14px;background:#f0f0f1;border-top:1px solid #c3d9d0;padding:12px 0}
        .ab-savebar[hidden]{display:none}
        .ab-savebar .button-primary{padding:4px 28px;font-size:14px}
        .ab-unsaved{font-size:13px;font-weight:600;color:#8a5a0b;visibility:hidden}
        .ab-savebar.is-dirty .ab-unsaved{visibility:visible}
        @media (max-width:782px){.ab-field-row{grid-template-columns:1fr}.ab-screens{flex-direction:column}}
        </style>
        <?php
    }

    /**
     * @param string $current 'amir-settings' | 'amir-personalization'
     * @param array<string,array{0:string,1:string}> $screens slug => [título, qué se hace ahí]
     */
    public static function screen_switcher( string $current, array $screens ): void {
        echo '<nav class="ab-screens">';
        foreach ( $screens as $slug => [ $title, $summary ] ) {
            printf(
                '<a href="%s"%s><strong>%s</strong><span>%s</span></a>',
                esc_url( admin_url( 'admin.php?page=' . $slug ) ),
                $slug === $current ? ' aria-current="page"' : '',
                esc_html( $title ),
                esc_html( $summary )
            );
        }
        echo '</nav>';
    }

    /**
     * @param string               $page  slug de la pantalla
     * @param array<string,string> $tabs  id => etiqueta
     */
    public static function tabs( string $page, array $tabs, string $active ): void {
        printf( '<style id="ab-tab-style">[data-ab-panel]:not([data-ab-panel="%s"]){display:none!important}</style>', esc_attr( $active ) );
        echo '<nav class="ab-tabs nav-tab-wrapper">';
        foreach ( $tabs as $id => $label ) {
            printf(
                '<a class="nav-tab%s" data-ab-tab="%s" href="%s"%s>%s</a>',
                $id === $active ? ' nav-tab-active' : '',
                esc_attr( $id ),
                esc_url( admin_url( 'admin.php?page=' . $page . '&tab=' . $id ) ),
                $id === $active ? ' aria-current="true"' : '',
                esc_html( $label )
            );
        }
        echo '</nav>';
    }

    /**
     * @param string[] $tabs pestañas en las que se muestra la barra
     */
    public static function save_bar( string $button, string $unsaved, array $tabs, string $active ): void {
        printf(
            '<div class="ab-savebar" data-ab-savebar="%s"%s><button type="submit" class="button button-primary">%s</button><span class="ab-unsaved" role="status">%s</span></div>',
            esc_attr( implode( ' ', $tabs ) ),
            in_array( $active, $tabs, true ) ? '' : ' hidden',
            esc_html( $button ),
            esc_html( $unsaved )
        );
    }

    public static function script(): void {
        ?>
        <script>
        (function(){
          var style = document.getElementById('ab-tab-style');
          var links = document.querySelectorAll('[data-ab-tab]');
          var bar   = document.querySelector('[data-ab-savebar]');
          var form  = bar ? bar.closest('form') : null;
          var dirty = false;

          function show(id) {
            style.textContent = '[data-ab-panel]:not([data-ab-panel="' + id + '"]){display:none!important}';
            links.forEach(function (a) {
              var on = a.dataset.abTab === id;
              a.classList.toggle('nav-tab-active', on);
              if (on) { a.setAttribute('aria-current', 'true'); } else { a.removeAttribute('aria-current'); }
            });
            if (bar) { bar.hidden = bar.dataset.abSavebar.split(' ').indexOf(id) === -1; }
            // La URL recuerda la pestaña: los formularios sin action vuelven acá al guardar.
            var url = new URL(window.location.href);
            url.searchParams.set('tab', id);
            window.history.replaceState(null, '', url.toString());
          }

          links.forEach(function (a) {
            a.addEventListener('click', function (e) {
              if (e.metaKey || e.ctrlKey || e.shiftKey) { return; }
              e.preventDefault();
              show(a.dataset.abTab);
            });
          });

          if (!form) { return; }

          // Un campo inválido en una pestaña oculta bloquearía el envío sin aviso.
          var jumped = false;
          form.addEventListener('invalid', function (e) {
            var panel = e.target.closest('[data-ab-panel]');
            if (panel && !jumped) { jumped = true; show(panel.dataset.abPanel); setTimeout(function () { jumped = false; }, 0); }
          }, true);

          function markDirty() { dirty = true; bar.classList.add('is-dirty'); }
          form.addEventListener('input', markDirty);
          form.addEventListener('change', markDirty);
          // Botones que cambian valores sin disparar eventos (selector de logo).
          form.addEventListener('ab:changed', markDirty);
          form.addEventListener('submit', function () { dirty = false; });
          window.addEventListener('beforeunload', function (e) {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
          });
        })();
        </script>
        <?php
    }
}
