<!--
	- SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
	- SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcAppSidebar
		v-if="board != null"
		:actions="[]"
		:name="board.title"
		@update:active="(value) => activeTabId = value"
		@close="closeSidebar">
		<NcAppSidebarTab
			id="sharing"
			:order="0"
			:name="t('deck', 'Sharing')">
			<template #icon>
				<SharingIcon :size="20" />
			</template>
			<SharingTabSidebar :board="board" />
		</NcAppSidebarTab>

		<NcAppSidebarTab
			id="tags"
			:order="1"
			:name="t('deck', 'Tags')">
			<template #icon>
				<TagsIcon :size="20" />
			</template>
			<TagsTabSidebar :board="board" />
		</NcAppSidebarTab>

		<NcAppSidebarTab
			v-if="canEdit"
			id="deleted"
			:order="2"
			:name="t('deck', 'Deleted items')">
			<template #icon>
				<TrashIcon :size="20" />
			</template>
			<DeletedTabSidebar :board="board" />
		</NcAppSidebarTab>

		<NcAppSidebarTab
			v-if="hasActivity"
			id="activity"
			:order="3"
			:name="t('deck', 'Activity')">
			<template #icon>
				<ActivityIcon :size="20" />
			</template>
			<TimelineTabSidebar :board="board" :isActive="activeTabId === 'activity'" />
		</NcAppSidebarTab>

		<NcAppSidebarTab
			v-if="canManage"
			id="settings"
			:order="4"
			:name="t('deck', 'Settings')">
			<template #icon>
				<CogIcon :size="20" />
			</template>
			<SettingsTabSidebar :board="board" />
		</NcAppSidebarTab>
	</NcAppSidebar>
</template>

<script>
import { NcAppSidebar, NcAppSidebarTab } from '@nextcloud/vue'
import { mapState } from 'pinia'
import CogIcon from 'vue-material-design-icons/CogOutline.vue'
import ActivityIcon from 'vue-material-design-icons/LightningBolt.vue'
import SharingIcon from 'vue-material-design-icons/ShareVariantOutline.vue'
import TagsIcon from 'vue-material-design-icons/TagMultipleOutline.vue'
import TrashIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import DeletedTabSidebar from './DeletedTabSidebar.vue'
import SettingsTabSidebar from './SettingsTabSidebar.vue'
import SharingTabSidebar from './SharingTabSidebar.vue'
import TagsTabSidebar from './TagsTabSidebar.vue'
import TimelineTabSidebar from './TimelineTabSidebar.vue'
import { useBoardStore } from '../../stores/board.js'
const capabilities = window.OC.getCapabilities()

export default {
	name: 'BoardSidebar',
	components: {
		NcAppSidebar,
		NcAppSidebarTab,
		SharingTabSidebar,
		TagsTabSidebar,
		DeletedTabSidebar,
		TimelineTabSidebar,
		SettingsTabSidebar,
		ActivityIcon,
		SharingIcon,
		TagsIcon,
		TrashIcon,
		CogIcon,
	},

	props: {
		id: {
			type: Number,
			required: true,
		},
	},

	data() {
		return {
			hasActivity: capabilities && capabilities.activity,
			// NcAppSidebar activates the first registered tab and only emits
			// update:active on later changes
			activeTabId: 'sharing',
		}
	},

	computed: {
		...mapState(useBoardStore, {
			board: 'currentBoard',
			canEdit: 'canEdit',
			canManage: 'canManage',
		}),
	},

	methods: {
		closeSidebar() {
			this.$router.push({ name: 'board' })
		},
	},
}
</script>

<style scoped lang="scss">
:deep {
	.app-sidebar-tabs__tab-caption,
	.app-sidebar-tabs__nav .checkbox-content__text {
		white-space: normal !important;
	}
}
</style>
