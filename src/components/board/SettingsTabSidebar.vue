<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="settings-tab">
		<NcTextField
			:modelValue="keyInput"
			:label="t('deck', 'Board key')"
			:placeholder="t('deck', 'e.g. QUEUE')"
			:disabled="!canManage || saving"
			@update:value="(value) => keyInput = value" />
		<p class="settings-hint">
			{{ t('deck', 'Used in card identifiers like {example} for search and linking.', { example: (normalizedKeyInput || board.key || 'KEY') + '-42' }) }}
		</p>

		<NcButton
			v-if="canManage"
			class="settings-save"
			variant="primary"
			:disabled="!keyChanged || saving"
			@click="startSave">
			{{ t('deck', 'Save key') }}
		</NcButton>

		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>

		<NcDialog
			:show="showConfirm"
			:name="t('deck', 'Change board key')"
			@close="showConfirm = false">
			<p>
				{{ t('deck', 'Changing the key will break existing references like "{old}". Cards will use "{new}" going forward.', { old: board.key, new: normalizedKeyInput }) }}
			</p>
			<template #actions>
				<NcButton @click="showConfirm = false">
					{{ t('deck', 'Cancel') }}
				</NcButton>
				<NcButton variant="primary" @click="save">
					{{ t('deck', 'Change key') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script>
import { NcButton, NcDialog, NcNoteCard, NcTextField } from '@nextcloud/vue'
import { mapActions, mapState } from 'pinia'
import { defineComponent } from 'vue'
import { useBoardStore } from '../../stores/board.js'

export default defineComponent({
	name: 'SettingsTabSidebar',
	components: {
		NcButton,
		NcDialog,
		NcNoteCard,
		NcTextField,
	},

	props: {
		board: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			keyInput: this.board.key ?? '',
			saving: false,
			showConfirm: false,
			error: null,
		}
	},

	computed: {
		...mapState(useBoardStore, {
			canManage: 'canManage',
		}),

		normalizedKeyInput() {
			return this.keyInput.toUpperCase().replace(/[^\p{L}\p{N}]/gu, '').slice(0, 16)
		},

		keyChanged() {
			return this.normalizedKeyInput !== (this.board.key ?? '')
		},
	},

	methods: {
		...mapActions(useBoardStore, {
			updateKeyInStore: 'updateKey',
		}),

		startSave() {
			this.error = null
			this.showConfirm = true
		},

		async save() {
			this.showConfirm = false
			this.saving = true
			try {
				await this.updateKeyInStore({ boardId: this.board.id, key: this.normalizedKeyInput })
				this.keyInput = this.normalizedKeyInput
			} catch (error) {
				this.error = error?.response?.data?.message ?? t('deck', 'The key could not be saved.')
			} finally {
				this.saving = false
			}
		},
	},
})
</script>

<style scoped lang="scss">
.settings-hint {
	color: var(--color-text-maxcontrast);
	margin: var(--default-grid-baseline) 0;
}

.settings-save {
	margin-top: var(--default-grid-baseline);
}
</style>
