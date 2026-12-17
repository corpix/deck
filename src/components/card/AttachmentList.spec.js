/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeAll, expect, it, jest } from '@jest/globals'
import { Buffer, File } from 'node:buffer'

jest.mock('@nextcloud/auth', () => ({}), { virtual: true })
jest.mock('@nextcloud/axios', () => ({}), { virtual: true })
jest.mock('@nextcloud/dialogs', () => ({
	getFilePickerBuilder: () => ({
		setMultiSelect: jest.fn().mockReturnThis(),
		setType: jest.fn().mockReturnThis(),
		allowDirectories: jest.fn().mockReturnThis(),
		build: jest.fn(),
	}),
}), { virtual: true })
jest.mock('@nextcloud/files', () => ({}), { virtual: true })
jest.mock('@nextcloud/initial-state', () => ({ loadState: jest.fn() }), { virtual: true })
jest.mock('@nextcloud/router', () => ({}), { virtual: true })
jest.mock('@nextcloud/vue', () => ({}), { virtual: true })
jest.mock('pinia', () => ({ mapActions: () => ({}), mapState: () => ({}) }))
jest.mock('../AttachmentDragAndDrop.vue', () => ({}))
jest.mock('../../logger.js', () => ({}))
jest.mock('../../mixins/attachmentUpload.js', () => ({}))
jest.mock('../../mixins/relativeDate.js', () => ({}))
jest.mock('../../stores/attachment.js', () => ({}))
jest.mock('../../stores/board.js', () => ({}))
jest.mock('../../stores/settings.js', () => ({}))

let AttachmentList
beforeAll(async () => {
	globalThis.t = (_app, message) => message
	try {
		({ default: AttachmentList } = await import('./AttachmentList.vue'))
	} finally {
		delete globalThis.t
	}
})

function clipboard() {
	const image = new File([Buffer.from('image bytes')], 'image.png', { type: 'image/png' })
	return {
		context: { $el: { offsetParent: {} }, canUploadLocalFiles: true, onLocalAttachmentSelected: jest.fn() },
		event: {
			clipboardData: {
				items: [
					{ kind: 'string', type: 'text/plain' },
					{ kind: 'file', type: image.type, getAsFile: () => image },
					{ kind: 'file', type: image.type, getAsFile: () => image },
				],
			},
			preventDefault: jest.fn(),
		},
	}
}

it('uploads pasted images as distinct Deck attachments', () => {
	const { context, event } = clipboard()

	AttachmentList.methods.handlePaste.call(context, event)

	expect(event.preventDefault).toHaveBeenCalledTimes(1)
	expect(context.onLocalAttachmentSelected.mock.calls).toEqual([
		[expect.objectContaining({ name: expect.stringMatching(/^Pasted-image-\d+-1\.png$/), type: 'image/png' }), 'file'],
		[expect.objectContaining({ name: expect.stringMatching(/^Pasted-image-\d+-2\.png$/), type: 'image/png' }), 'file'],
	])
})

it.each([
	['the attachment picker', { selectable: true }, {}],
	['a read-only board', { isReadOnly: true }, {}],
	['a hidden attachment tab', { $el: { offsetParent: null } }, {}],
	['an editable description', {}, { target: { isContentEditable: true } }],
])('leaves paste alone in %s', (_label, contextOverrides, eventOverrides) => {
	const { context, event } = clipboard()

	AttachmentList.methods.handlePaste.call({ ...context, ...contextOverrides }, { ...event, ...eventOverrides })

	expect(event.preventDefault).not.toHaveBeenCalled()
	expect(context.onLocalAttachmentSelected).not.toHaveBeenCalled()
})

it('intercepts image paste before a focused editor in the hidden Details tab can handle it', () => {
	const { context, event } = clipboard()
	event.target = {
		isContentEditable: true,
		closest: jest.fn().mockImplementation((selector) => selector === '#tab-details[aria-hidden="true"]' ? {} : null),
	}
	event.stopPropagation = jest.fn()

	AttachmentList.methods.handlePaste.call(context, event)

	expect(event.preventDefault).toHaveBeenCalledTimes(1)
	expect(event.stopPropagation).toHaveBeenCalledTimes(1)
	expect(context.onLocalAttachmentSelected).toHaveBeenCalledTimes(2)
})
