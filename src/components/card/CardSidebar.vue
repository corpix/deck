<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcAppSidebar
		v-if="boardStore.currentBoard && currentCard"
		ref="cardSidebar"
		v-model:nameEditable="isEditingTitle"
		:active="tabId"
		:name="displayTitle"
		:subtitle="subtitleTooltip"
		@update:name="(value) => titleEditing = value"
		@update:active="(value) => activeTabId = value"
		@dismissEditing="titleEditing = currentCard.title"
		@submitName="handleSubmitTitle"
		@opened="focusHeader"
		@close="closeSidebar">
		<template #subname>
			<span>{{ subtitle }}</span>
			<template v-if="cardOwner">
				<span> ⸱ </span>
				<NcUserBubble :user="cardOwner.uid" :displayName="cardOwner.displayName" />
			</template>
		</template>
		<template #secondary-actions>
			<NcActionButton v-if="cardDetailsInModal && settingsStore.isFullApp" icon="icon-menu-sidebar" @click.stop="closeModal()">
				{{ t('deck', 'Open in sidebar view') }}
			</NcActionButton>
			<NcActionButton v-else-if="settingsStore.isFullApp" icon="icon-external" @click.stop="showModal()">
				{{ t('deck', 'Open in bigger view') }}
			</NcActionButton>

			<CardMenuEntries :card="currentCard" :hideDetailsEntry="true" />
		</template>
		<template #description>
			<NcReferenceList
				v-if="currentCard.referenceData"
				:text="currentCard.title"
				:interactive="false" />
		</template>

		<NcAppSidebarTab
			id="details"
			:order="0"
			:name="t('deck', 'Details')">
			<CardSidebarTabDetails :card="currentCard" />
			<template #icon>
				<HomeIcon v-if="activeTabId === 'details'" :size="20" />
				<HomeOutlineIcon v-else :size="20" />
			</template>
		</NcAppSidebarTab>

		<NcAppSidebarTab
			id="attachments"
			:order="1"
			:name="t('deck', 'Attachments')">
			<template #icon>
				<AttachmentIcon :size="20" />
			</template>
			<CardSidebarTabAttachments :card="currentCard" />
		</NcAppSidebarTab>

		<NcAppSidebarTab
			id="comments"
			:order="2"
			:name="t('deck', 'Comments')">
			<template #icon>
				<CommentIcon v-if="activeTabId === 'comments'" :size="20" />
				<CommentOutlineIcon v-else :size="20" />
			</template>
			<CardSidebarTabComments :card="currentCard" :tabQuery="tabQuery" />
		</NcAppSidebarTab>

		<NcAppSidebarTab
			v-if="hasActivity"
			id="timeline"
			:order="3"
			:name="t('deck', 'Activity')">
			<template #icon>
				<ActivityIcon :size="20" />
			</template>
			<CardSidebarTabActivity :card="currentCard" :isActive="activeTabId === 'timeline'" />
		</NcAppSidebarTab>
		<template #tertiary-actions>
			<NcButton
				v-if="cardKey"
				type="button"
				variant="tertiary"
				:aria-label="t('deck', 'Copy card identifier')"
				:title="t('deck', 'Copy card identifier')"
				@click.stop="copyCardIdentifier">
				<template #icon>
					<ContentCopy :size="20" />
				</template>
			</NcButton>
		</template>
	</NcAppSidebar>
</template>

<script setup>
import { getCapabilities } from '@nextcloud/capabilities'
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { NcActionButton, NcAppSidebar, NcAppSidebarTab, NcButton, NcUserBubble, useFormatRelativeTime, useFormatTime } from '@nextcloud/vue'
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue'
import { useRouter } from 'vue-router'
import { NcReferenceList } from '@nextcloud/vue/components/NcRichText'
import CommentIcon from 'vue-material-design-icons/Comment.vue'
import CommentOutlineIcon from 'vue-material-design-icons/CommentOutline.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import HomeIcon from 'vue-material-design-icons/Home.vue'
import HomeOutlineIcon from 'vue-material-design-icons/HomeOutline.vue'
import ActivityIcon from 'vue-material-design-icons/LightningBolt.vue'
import AttachmentIcon from 'vue-material-design-icons/Paperclip.vue'
import CardMenuEntries from '../cards/NcActionsCardMenuEntries.vue'
import CardSidebarTabActivity from './CardSidebarTabActivity.vue'
import CardSidebarTabAttachments from './CardSidebarTabAttachments.vue'
import CardSidebarTabComments from './CardSidebarTabComments.vue'
import CardSidebarTabDetails from './CardSidebarTabDetails.vue'
import { useBoardStore } from '../../stores/board.js'
import { useCardStore } from '../../stores/card.js'
import { useSettingsStore } from '../../stores/settings.js'

const { id, tabId, tabQuery } = defineProps({
	id: {
		type: Number,
		required: true,
	},
	tabId: {
		type: String,
		required: false,
		default: null,
	},
	tabQuery: {
		type: String,
		required: false,
		default: null,
	},
})

const emit = defineEmits(['close'])

const capabilities = getCapabilities()

const router = useRouter()

const settingsStore = useSettingsStore()
const cardStore = useCardStore()
const boardStore = useBoardStore()

const isEditingTitle = ref(false)
const titleEditing = ref('')
const hasActivity = ref(capabilities && capabilities.activity)
const activeTabId = ref(tabId || 'details')

const cardSidebar = useTemplateRef('cardSidebar')

const currentCard = computed(() => cardStore.cardById(id))

const cardOwnerDisplayName = computed(() => {
	return currentCard.value.owner?.displayname ?? currentCard.value.owner?.uid ?? currentCard.value.owner ?? null
})
const cardOwner = computed(() => {
	const owner = currentCard.value.owner
	if (!owner) {
		return null
	}
	return {
		uid: owner?.uid ?? (typeof owner === 'string' ? owner : null),
		displayName: cardOwnerDisplayName.value,
	}
})
const modifiedTimestamp = computed(() => currentCard.value?.lastModified ? currentCard.value.lastModified * 1000 : null)
const createdTimestamp = computed(() => currentCard.value?.createdAt ? currentCard.value.createdAt * 1000 : null)

const modifiedDate = useFormatRelativeTime(modifiedTimestamp, { ignoreSeconds: true, relativeTime: 'short' })
const createdDate = useFormatRelativeTime(createdTimestamp, { ignoreSeconds: true, relativeTime: 'short' })
const modifiedDateAbsolute = useFormatTime(modifiedTimestamp)
const createdDateAbsolute = useFormatTime(createdTimestamp)

const subtitle = computed(() => {
	const base = t('deck', 'Modified: {modifiedDate} ⸱ Created: {createdDate}', {
		modifiedDate: modifiedDate.value,
		createdDate: createdDate.value,
	})
	// currentCard carries the stable key when the board has one
	const key = currentCard.value?.key
	return key ? `${key} ⸱ ${base}` : base
})

const subtitleTooltip = computed(() => {
	const owner = cardOwnerDisplayName.value
	if (owner) {
		return t('deck', 'Modified: {modifiedDate}\nCreated: {createdDate}\nCreated by: {owner}', {
			modifiedDate: modifiedDateAbsolute.value,
			createdDate: createdDateAbsolute.value,
			owner,
		})
	}

	return t('deck', 'Modified: {modifiedDate}\nCreated: {createdDate}', {
		modifiedDate: modifiedDate.value,
		createdDate: createdDate.value,
	})
})

const cardDetailsInModal = computed({
	get() {
		return settingsStore.configByKey('cardDetailsInModal')
	},
	set(newValue) {
		settingsStore.setConfig({ cardDetailsInModal: newValue })
	},
})

const cardKey = computed(() => {
	const boardKey = boardStore.currentBoard?.key ?? currentCard.value?.key
	if (!boardKey || !Number.isInteger(currentCard.value?.id)) {
		return null
	}
	return `${boardKey}-${currentCard.value.id}`
})

const displayTitle = computed(() => {
	if (isEditingTitle.value) {
		return titleEditing.value
	}
	const key = cardKey.value
	const reference = currentCard.value.referenceData
	const base = reference ? reference.openGraphObject.name : currentCard.value.title
	return key ? `${key} ${base}` : base
})

async function copyCardIdentifier() {
	try {
		await navigator.clipboard.writeText(`${cardKey.value}: ${currentCard.value.title}`)
		showSuccess(t('deck', 'Card identifier copied'))
	} catch (error) {
		showError(t('deck', 'The card identifier could not be copied'))
	}
}

watch(() => currentCard.value?.title, (newTitle) => {
	titleEditing.value = newTitle ?? ''
}, { immediate: true })

// Only a different card should move the focus. Watching the object deeply
// would fire on every property update of the very same card, where old and
// new value are identical anyway.
watch(() => currentCard.value?.id, () => {
	focusHeader()
})

/**
 *
 */
function focusHeader() {
	nextTick(() => {
		const header = cardSidebar.value?.$el.querySelector('.app-sidebar-header__mainname')
		if (header) {
			header.focus()
		}
	})
}

/**
 *
 */
function handleSubmitTitle() {
	if (titleEditing.value.trim() === '') {
		showError(t('deck', 'The title cannot be empty.'))
		return
	}
	isEditingTitle.value = false
	// The displayed title carries the card key prefix; never store it
	const title = cardKey.value
		? titleEditing.value.replace(new RegExp(`^${cardKey.value}\\s+`), '')
		: titleEditing.value
	cardStore.updateCardTitle({
		...currentCard.value,
		title,
	})
}

/**
 *
 */
function closeSidebar() {
	if (settingsStore.hasCardSaveError) {
		showWarning(t('deck', 'Cannot close unsaved card!'))
		return
	}
	if (router) {
		router.push({ name: 'board' })
	}
	emit('close')
}

/**
 *
 */
function showModal() {
	settingsStore.setConfig({ cardDetailsInModal: true })
}
/**
 *
 */
function closeModal() {
	settingsStore.setConfig({ cardDetailsInModal: false })
}
</script>

<style lang="scss">

section.app-sidebar__tab--active {
	min-height: auto;
	display: flex;
	flex-direction: column;
	height: 100%;
}

.modal-container {
	overflow: hidden;
}

// FIXME: Obivously we should at some point not randomly reuse the sidebar component
// since this is not oficially supported
.modal__card .app-sidebar {
	box-sizing: unset;
	$modal-padding: 14px;
	border: 0;
	width: auto !important;
	position: relative !important;
	top: 0;
	inset-inline: 0;
	min-height: calc(100vh - var(--header-height) * 4);
	padding: 0 14px;
	height: 97%;
	overflow: hidden !important;
	user-select: text;
	-webkit-user-select: text;

	.app-sidebar-header__mainname-container {
		padding-top: calc(var(--default-grid-baseline, 4px) * 2);
	}

	.app-sidebar-tabs {
		max-height: 90%;
	}

	.app-sidebar__tab {
		min-height: calc(100% - 20px);
		max-height: calc(100% - 20px);
	}

	// FIXME: test
	&:deep {
		.app-sidebar-header {
			position: sticky;
			top: 0;
			z-index: 100;
			background-color: var(--color-main-background);
		}
		.app-sidebar-tabs__nav {
			position: sticky;
			top: 87px;
			margin: 0;
			z-index: 100;
			background-color: var(--color-main-background);
		}

		.app-sidebar__tab {
			overflow: initial;
		}

		#emptycontent, .emptycontent {
			margin-top: 88px;
		}
	}
}

</style>
