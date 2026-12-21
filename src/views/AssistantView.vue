<template>
	<div class="cn-page cn-assistant">
		<header class="cn-page-header">
			<div>
				<span class="cn-eyebrow">{{ tr('Kitchen assistant') }}</span>
				<h1>{{ tr('What shall we cook?') }}</h1>
				<p>{{ tr('Your AI sous-chef knows your recipes and helps with ideas, leftovers and cooking questions.') }}</p>
			</div>
		</header>
		<div class="cn-card cn-assistant__panel">
			<AssistantChat :initial-question="initialQuestion" />
		</div>
	</div>
</template>

<script setup lang="ts">
import { useRoute } from 'vue-router'
import AssistantChat from '../components/AssistantChat.vue'
import { tr } from '../utils/format'

const route = useRoute()
const initialQuestion = typeof route.query.q === 'string' ? route.query.q : undefined
</script>

<style scoped lang="scss">
.cn-assistant {
	max-width: 920px;
	height: 100%;
	display: flex;
	flex-direction: column;

	&__panel {
		flex: 1;
		min-height: 420px;
		height: calc(100vh - 290px);
		padding: 16px;
		display: flex;
		flex-direction: column;
	}
}
</style>
