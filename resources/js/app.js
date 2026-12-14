/* ENTRADA DE LA INTERFAZ — dependencias, estilos e inicialización. Conservar el orden de importación. */

import './bootstrap';
import 'bootstrap';
import './icon-motion';
import './product-interactions';
import { initOrderInteractions } from './order-interactions';
import '../css/refinements.css';
import '../css/themes.css';
import '../css/workspace.css';
import '../css/accents.css';
import '../css/dashboard-refresh.css';
import '../css/login-refresh.css';
import './dashboard-interactions';
import './theme-mode';
import '../css/navigation.css';
import '../css/workspace-consistency.css';
import '../css/role-priorities.css';
import '../css/service-alerts.css';
import '../css/charcoal-theme.css';
import '../css/icon-motion.css';
import '../css/button-hierarchy.css';
import '../css/icon-palette.css';
import '../css/order-editor.css';
import './service-alerts';
import { initWorkspaceNavigation } from './workspace-navigation';
import { initSidebarInteractions } from './sidebar-interactions';

// MENÚ Y CAMBIO DE SECCIÓN — reiniciar solo los controles del contenido reemplazado.
initSidebarInteractions();
document.addEventListener('soffy:navigated', () => initOrderInteractions());

// CONTRASEÑA — alternar visibilidad e iconos sin modificar la autenticación.
window.togglePasswordVisibility = (button) => {
    const input = document.getElementById(button.dataset.target);

    if (!input) {
        return;
    }

    const showingPassword = input.type === 'password';
    input.type = showingPassword ? 'text' : 'password';
    button.setAttribute('aria-label', showingPassword ? 'Ocultar contraseña' : 'Mostrar contraseña');
    button.setAttribute('aria-pressed', showingPassword ? 'true' : 'false');

    const visibleIcon = button.querySelector('[data-password-icon="visible"]');
    const hiddenIcon = button.querySelector('[data-password-icon="hidden"]');

    if (visibleIcon && hiddenIcon) {
        // SVG icons need the attribute: HTMLElement.hidden does not reflect on SVGElement.
        visibleIcon.toggleAttribute('hidden', showingPassword);
        hiddenIcon.toggleAttribute('hidden', !showingPassword);
    }

    input.focus({ preventScroll: true });
};

// ARRANQUE — formulario de pedidos y navegación progresiva del panel.
initOrderInteractions();
initWorkspaceNavigation(document, window);
