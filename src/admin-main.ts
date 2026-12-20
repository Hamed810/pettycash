import { createPinia } from 'pinia'
import { createApp } from 'vue'
import SettingsWorkspaceView from './views/settings/SettingsWorkspaceView.vue'

// Only the non-delegated, server-authorized settings template provides this mount.
// Do not mount the main application or use its hash router inside the Nextcloud host.
const mount = document.getElementById('pettycash-admin-settings')
if (mount?.dataset.applicationUrl) {
	createApp(SettingsWorkspaceView, { applicationUrl: mount.dataset.applicationUrl })
		.use(createPinia())
		.mount(mount)
}
