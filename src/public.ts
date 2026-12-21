import { createApp } from 'vue'
import PublicRecipe from './views/PublicRecipe.vue'
import './styles.scss'

const root = document.getElementById('cooknest-public')
if (root) {
	createApp(PublicRecipe, { token: root.dataset.token ?? '' }).mount(root)
}
