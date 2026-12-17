<!--
  - SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div v-if="card" class="cardid">
		<span>{{ displayId }}</span>
	</div>
</template>

<script>
import { mapState } from 'pinia'
import { useBoardStore } from '../../../stores/board.js'

export default {
	name: 'CardId',
	props: {
		card: {
			type: Object,
			default: null,
		},
	},

	computed: {
		...mapState(useBoardStore, {
			currentBoardKey: (state) => state.currentBoard?.key ?? null,
		}),

		displayId() {
			// The kanban view shows the current board's cards, so the board key
			// from the store is authoritative; enriched cards may also carry it
			const boardKey = this.currentBoardKey ?? this.card?.key
			if (!boardKey || !Number.isInteger(this.card?.id)) {
				return `#${this.card.id}`
			}
			return `${boardKey}-${this.card.id}`
		},
	},
}
</script>

<style lang="scss" scoped>
	.cardid {
		font-size: .9em;
	}
</style>
