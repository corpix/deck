/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, jest } from '@jest/globals'
import DependentCardsSelector from './DependentCardsSelector.vue'

jest.mock('@nextcloud/router', () => ({}), { virtual: true })
jest.mock('@nextcloud/vue', () => ({}), { virtual: true })
jest.mock('pinia', () => ({
	mapActions: () => ({}),
	mapState: () => ({}),
}))
jest.mock('../../stores/card.js', () => ({}))
jest.mock('../../stores/stack.js', () => ({}))
jest.mock('vue-material-design-icons/ArrowUpLeft.vue', () => ({}))
jest.mock('vue-material-design-icons/CheckCircle.vue', () => ({}))
jest.mock('vue-material-design-icons/CircleOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Close.vue', () => ({}))
jest.mock('vue-material-design-icons/ListBoxOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))
jest.mock('./CardDetailEntry.vue', () => ({}))

const { linkedCardIds, candidateCards } = DependentCardsSelector.computed

const CARDS = [
	{ id: 1, title: 'Self', stackId: 10 },
	{ id: 2, title: 'Downstream', stackId: 10 },
	{ id: 3, title: 'Upstream', stackId: 10 },
	{ id: 4, title: 'Unlinked', stackId: 10 },
	{ id: 5, title: 'Other board', stackId: 11 },
]

function context({ direction = 'downstream', dependentCards = [], dependsOn = [] } = {}) {
	return {
		direction,
		card: { id: 1, stackId: 10, dependentCards, dependsOn },
		get isDownstream() {
			return DependentCardsSelector.computed.isDownstream.call(this)
		},
		get linkedCardIds() {
			return DependentCardsSelector.computed.linkedCardIds.call(this)
		},
		get oppositeLinkedCardIds() {
			return DependentCardsSelector.computed.oppositeLinkedCardIds.call(this)
		},
		cards: CARDS,
		getCardBoardId: (card) => card.stackId === 11 ? 11 : 10,
	}
}

describe('DependentCardsSelector', () => {
	it('links downstream cards from dependentCards', () => {
		expect(linkedCardIds.call(context({ dependentCards: [2] }))).toEqual([2])
	})

	it('links upstream cards from dependsOn', () => {
		expect(linkedCardIds.call(context({ direction: 'upstream', dependsOn: [3] }))).toEqual([3])
	})

	it('ignores malformed linked ids', () => {
		expect(linkedCardIds.call(context({ dependentCards: [2, 'x', null] }))).toEqual([2])
	})

	it('offers unlinked same-board cards downstream, excluding the opposite direction', () => {
		const candidates = candidateCards.call(context({
			dependentCards: [2],
			dependsOn: [3],
		}))
		expect(candidates.map((card) => card.id)).toEqual([4])
	})

	it('offers unlinked same-board cards upstream, excluding the opposite direction', () => {
		const candidates = candidateCards.call(context({
			direction: 'upstream',
			dependentCards: [2],
			dependsOn: [3],
		}))
		expect(candidates.map((card) => card.id)).toEqual([4])
	})

	it('excludes cards on other boards', () => {
		const candidates = candidateCards.call(context())
		expect(candidates.map((card) => card.id)).toEqual([2, 3, 4])
	})
})
