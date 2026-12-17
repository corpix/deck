<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<CardDetailEntry
		v-if="visible"
		:label="sectionLabel"
		data-test="card-refs-section">
		<template #icon>
			<SourceCommit :size="20" class="refs-icon" />
		</template>

		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>

		<div class="refs-groups">
			<div v-for="group in refGroups" :key="group.type" class="refs-group">
				<button
					class="refs-group__toggle"
					type="button"
					@click="collapsed[group.type] = !collapsed[group.type]">
					<MenuDown :size="16" :class="{ collapsed: collapsed[group.type] }" />
					<span>{{ group.label }}</span>
					<span class="refs-group__count">{{ group.refs.length }}</span>
				</button>
				<ul v-if="!collapsed[group.type]" class="refs-list">
					<li v-for="ref in group.refs" :key="ref.id" class="refs-item">
						<a
							class="refs-link"
							:href="ref.url"
							target="_blank"
							rel="noopener noreferrer">
							<span class="refs-sha">{{ shortSha(ref) }}</span>
							<span class="refs-message">{{ firstLine(ref) }}</span>
						</a>
						<span class="refs-meta">{{ refAuthor(ref) }} ⸱ {{ relativeDate(ref.data.authoredAt * 1000) }}</span>
						<NcButton
							v-if="canEdit"
							type="button"
							variant="tertiary"
							:aria-label="t('deck', 'Remove reference')"
							:title="t('deck', 'Remove reference')"
							@click.stop="removeRef(ref)">
							<template #icon>
								<Close :size="20" />
							</template>
						</NcButton>
					</li>
				</ul>
			</div>
		</div>
	</CardDetailEntry>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import { defineComponent } from 'vue'
import Close from 'vue-material-design-icons/Close.vue'
import MenuDown from 'vue-material-design-icons/MenuDown.vue'
import SourceCommit from 'vue-material-design-icons/SourceCommit.vue'
import CardDetailEntry from './CardDetailEntry.vue'
import relativeDate from '../../mixins/relativeDate.js'

const TYPE_LABELS = {
	'gitea:commit': 'Commits',
}

export default defineComponent({
	name: 'CardRefsSection',
	components: {
		CardDetailEntry,
		Close,
		MenuDown,
		SourceCommit,
		NcButton,
		NcNoteCard,
	},

	mixins: [relativeDate],

	props: {
		card: {
			type: Object,
			default: null,
		},

		canEdit: {
			type: Boolean,
			default: false,
		},
	},

	data() {
		return {
			refs: [],
			loading: true,
			error: null,
			collapsed: {},
		}
	},

	computed: {
		visible() {
			return !this.loading && (this.error !== null || this.refGroups.length > 0)
		},

		refGroups() {
			const byType = new Map()
			for (const ref of this.refs) {
				if (!byType.has(ref.type)) {
					byType.set(ref.type, [])
				}
				byType.get(ref.type).push(ref)
			}
			return [...byType.entries()].map(([type, refs]) => ({
				type,
				refs,
				label: TYPE_LABELS[type] ?? type,
			}))
		},

		sectionLabel() {
			return t('deck', 'External references')
		},
	},

	async mounted() {
		if (!this.card?.id) {
			this.loading = false
			return
		}
		try {
			const response = await axios.get(generateOcsUrl(`/apps/deck/api/v1.0/cards/${this.card.id}/refs`))
			this.refs = response.data.ocs.data
		} catch (error) {
			this.error = t('deck', 'External references could not be loaded.')
		} finally {
			this.loading = false
		}
	},

	methods: {
		shortSha(ref) {
			return (ref.data?.sha ?? '').slice(0, 7)
		},

		firstLine(ref) {
			return (ref.data?.message ?? '').split('\n')[0]
		},

		refAuthor(ref) {
			return ref.data?.authorName ?? ''
		},

		async removeRef(ref) {
			this.error = null
			const before = this.refs
			this.refs = this.refs.filter((candidate) => candidate.id !== ref.id)
			try {
				await axios.delete(generateOcsUrl(`/apps/deck/api/v1.0/cards/${this.card.id}/refs/${ref.id}`))
			} catch (error) {
				this.refs = before
				this.error = t('deck', 'The reference could not be removed.')
			}
		},
	},
})
</script>

<style scoped lang="scss">
.refs-icon {
	color: var(--color-warning);
}

.refs-groups {
	width: 100%;
}

.refs-group__toggle {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	width: 100%;
	padding: var(--default-grid-baseline) 0;
	border: none;
	background: none;
	color: var(--color-main-text);
	cursor: pointer;
	font-weight: bold;

	.collapsed {
		transform: rotate(-90deg);
	}
}

.refs-group__count {
	color: var(--color-text-maxcontrast);
}

.refs-list {
	width: 100%;
	margin: 0;
	padding: 0;
	list-style: none;
}

.refs-item {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	margin-bottom: var(--default-grid-baseline);
	border-inline-start: 2px solid var(--color-warning);
	padding-inline-start: var(--default-grid-baseline);
}

.refs-link {
	display: flex;
	flex-direction: column;
	flex-grow: 1;
	min-width: 0;
	color: var(--color-main-text);
}

.refs-sha {
	font-family: var(--font-family-monospace, monospace);
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
}

.refs-message {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.refs-meta {
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
	white-space: nowrap;
}
</style>
