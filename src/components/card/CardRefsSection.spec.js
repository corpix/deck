/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, jest } from '@jest/globals'
import CardRefsSection from './CardRefsSection.vue'

jest.mock('@nextcloud/axios', () => ({ get: jest.fn() }), { virtual: true })
jest.mock('@nextcloud/router', () => ({ generateOcsUrl: jest.fn() }), { virtual: true })
jest.mock('@nextcloud/vue', () => ({}), { virtual: true })
jest.mock('vue-material-design-icons/Close.vue', () => ({}), { virtual: true })
jest.mock('vue-material-design-icons/MenuDown.vue', () => ({}), { virtual: true })
jest.mock('vue-material-design-icons/SourceCommit.vue', () => ({}), { virtual: true })
jest.mock('../../mixins/relativeDate.js', () => ({ __esModule: true, default: {} }), { virtual: true })
jest.mock('./CardDetailEntry.vue', () => ({}), { virtual: true })

function context({ loading = false, error = null, refs = [] } = {}) {
	return {
		loading,
		error,
		refs,
		collapsed: {},
		get refGroups() {
			return CardRefsSection.computed.refGroups.call(this)
		},
	}
}

describe('refs section visibility', () => {
	it('stays hidden while refs are loading', () => {
		const ctx = context({ loading: true, refs: [{ id: 1, type: 'gitea:commit' }] })
		expect(CardRefsSection.computed.visible.call(ctx)).toBe(false)
	})

	it('is hidden when the card has no refs', () => {
		expect(CardRefsSection.computed.visible.call(context())).toBe(false)
	})

	it('is visible once a ref is attached', () => {
		const ctx = context({ refs: [{ id: 1, type: 'gitea:commit' }] })
		expect(CardRefsSection.computed.visible.call(ctx)).toBe(true)
	})

	it('groups refs under a labeled section', () => {
		const ctx = context({ refs: [{ id: 1, type: 'gitea:commit' }] })
		const groups = CardRefsSection.computed.refGroups.call(ctx)
		expect(groups).toHaveLength(1)
		expect(groups[0].label).toBe('Commits')
		expect(groups[0].refs).toHaveLength(1)
	})

	it('stays visible on load errors so the failure is shown', () => {
		const ctx = context({ error: 'boom' })
		expect(CardRefsSection.computed.visible.call(ctx)).toBe(true)
	})
})
