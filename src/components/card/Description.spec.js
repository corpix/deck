/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals'
import { generateUrl } from '@nextcloud/router'
import { markRaw, reactive } from 'vue'
import Description from './Description.vue'
import logger from '../../logger.js'

jest.mock('@nextcloud/dialogs', () => ({ showError: jest.fn(), showWarning: jest.fn() }), { virtual: true })
jest.mock('@nextcloud/initial-state', () => ({ loadState: jest.fn() }), { virtual: true })
jest.mock('@nextcloud/files', () => ({ formatFileSize: jest.fn() }), { virtual: true })
jest.mock('@nextcloud/router', () => ({ generateUrl: jest.fn() }), { virtual: true })
jest.mock('@nextcloud/vue', () => ({}), { virtual: true })
jest.mock('pinia', () => ({ mapActions: () => ({}), mapState: () => ({}) }))
jest.mock('vue-easymde', () => ({}))
jest.mock('vue-material-design-icons/Paperclip.vue', () => ({}))
jest.mock('./AttachmentList.vue', () => ({}))
jest.mock('../../logger.js', () => ({ __esModule: true, default: { error: jest.fn() } }))
jest.mock('../../stores/attachment.js', () => ({}))
jest.mock('../../stores/card.js', () => ({}))
jest.mock('../../stores/settings.js', () => ({}))

const originalWindow = global.window
const originalDocument = global.document
const originalTranslate = global.t

function context(collaborative = true) {
	return reactive({
		collaborative,
		canEdit: true,
		card: { id: 20, description: 'Existing description' },
		$refs: { editor: {} },
		editor: null,
		imageUploads: markRaw(new Map()),
		failedImageUploads: [],
		maxUploadSize: -1,
		createAttachment: jest.fn(),
		updateImagePlaceholder: Description.methods.updateImagePlaceholder,
		uploadPastedImage: jest.fn(Description.methods.uploadPastedImage),
		disposed: false,
		descriptionSaveTimeout: null,
		saveDescription: jest.fn().mockResolvedValue(),
		updateDescription: jest.fn(),
		setCardDescriptionInStore: jest.fn(),
		destroyEditor() {
			return Description.methods.destroyEditor.call(this)
		},
	})
}

beforeEach(() => {
	jest.clearAllMocks()
	global.t = (_app, message) => message
	generateUrl.mockImplementation((path, params) => path.replace(/\{(\w+)\}/g, (_match, key) => params[key]))
	global.window = { location: { origin: 'https://cloud.example' }, OCA: { Text: {
		createCollaborativeEditor: jest.fn(),
		createMarkdownContentEditor: jest.fn(),
	} } }
})

afterEach(() => {
	global.window = originalWindow
	global.document = originalDocument
	global.t = originalTranslate
})

describe('description editor lifecycle', () => {
	it.each([true, false])('keeps Text instances with private fields out of Vue reactivity (collaborative: %s)', async (collaborative) => {
		class Editor {
			#destroyed = false
			destroy() {
				this.#destroyed = true
			}

			get destroyed() {
				return this.#destroyed
			}
		}
		const editor = new Editor()
		const description = context(collaborative)
		window.OCA.Text.createCollaborativeEditor.mockResolvedValue(editor)
		window.OCA.Text.createMarkdownContentEditor.mockResolvedValue(editor)

		await Description.methods.setupEditor.call(description)
		expect(description.editor).toBe(editor)
		await Description.beforeUnmount.call(description)
		expect(editor.destroyed).toBe(true)
		expect(description.editor).toBeNull()
		expect(logger.error).not.toHaveBeenCalled()
	})

	it('passes the card context and permissions to Text', async () => {
		const description = context()
		description.canEdit = false
		window.OCA.Text.createCollaborativeEditor.mockResolvedValue({ destroy: jest.fn() })
		await Description.methods.setupEditor.call(description)
		expect(window.OCA.Text.createCollaborativeEditor).toHaveBeenCalledWith({
			context: { type: 'deck_card', id: 20 },
			el: description.$refs.editor,
			readOnly: true,
			onUpdate: expect.any(Function),
		})
	})

	it('mirrors collaborative edits into the card store without saving', async () => {
		const description = context()
		window.OCA.Text.createCollaborativeEditor.mockResolvedValue({ destroy: jest.fn() })
		await Description.methods.setupEditor.call(description)
		const { onUpdate } = window.OCA.Text.createCollaborativeEditor.mock.calls[0][0]
		onUpdate({ markdown: 'Updated description' })
		expect(description.setCardDescriptionInStore).toHaveBeenCalledWith({ cardId: 20, description: 'Updated description' })
		expect(description.saveDescription).not.toHaveBeenCalled()
	})

	it('does not create an editor after unmount during initial cleanup', async () => {
		const description = context()
		const setup = Description.methods.setupEditor.call(description)
		await Description.beforeUnmount.call(description)
		await setup
		expect(window.OCA.Text.createCollaborativeEditor).not.toHaveBeenCalled()
	})

	it.each([true, false])('destroys an editor resolved after unmount (collaborative: %s)', async (collaborative) => {
		let resolveEditor
		const loading = new Promise((resolve) => {
			resolveEditor = resolve
		})
		window.OCA.Text.createCollaborativeEditor.mockReturnValue(loading)
		window.OCA.Text.createMarkdownContentEditor.mockReturnValue(loading)
		const description = context(collaborative)
		const setup = Description.methods.setupEditor.call(description)
		await Promise.resolve()
		await Promise.resolve()
		await Description.beforeUnmount.call(description)
		const editor = { destroy: jest.fn() }
		resolveEditor(editor)
		await setup
		expect(editor.destroy).toHaveBeenCalledTimes(1)
		expect(description.editor).toBeNull()
	})

	it('destroys an existing instance only once', async () => {
		const description = context()
		const editor = { destroy: jest.fn() }
		description.editor = editor
		await description.destroyEditor()
		await description.destroyEditor()
		expect(editor.destroy).toHaveBeenCalledTimes(1)
	})

	it('saves pending non-collaborative content before destroying the editor', async () => {
		const description = context(false)
		const destroy = jest.fn(() => expect(description.saveDescription).toHaveBeenCalled())
		description.editor = { destroy }
		await description.destroyEditor()
		expect(destroy).toHaveBeenCalledTimes(1)
	})

	it('saves a checkbox toggled in the preview', async () => {
		const description = context(false)
		description.card.description = '- [ ] first\n- [ ] second'
		global.document = { querySelector: () => ({ querySelectorAll: () => [{ id: 'task-item-0' }, { id: 'task-item-1' }] }) }
		await Description.methods.clickedPreview.call(description, {
			target: { id: 'task-item-1', getAttribute: () => 'checkbox' },
		})
		expect(description.description).toBe('- [ ] first\n- [x] second')
		expect(description.saveDescription).toHaveBeenCalled()
	})

	it('reports editor destruction failures', async () => {
		const description = context()
		const error = new Error('Unmount failed')
		description.editor = { destroy: jest.fn(() => {
			throw error
		}) }
		await description.destroyEditor()
		expect(logger.error).toHaveBeenCalledWith('Error destroying text editor', { error })
		expect(description.editor).toBeNull()
	})
})

function imagePasteContext() {
	const description = context()
	description.editor = markRaw({ destroy: jest.fn(), save: jest.fn() })
	const nodes = new Map()
	const transaction = {
		setNodeMarkup: jest.fn((position, _type, attrs) => { nodes.get(position).attrs = attrs }),
		delete: jest.fn((position) => nodes.delete(position)),
	}
	const editor = {
		isEditable: true,
		state: {
			selection: { empty: true },
			doc: { descendants: (callback) => nodes.forEach((node, pos) => callback(node, pos)) },
			tr: transaction,
		},
		view: { dispatch: jest.fn() },
		commands: {
			setImage: jest.fn((attrs) => {
				nodes.set(nodes.size + 1, { type: { name: 'image' }, attrs, nodeSize: 1 })
				return true
			}),
		},
	}
	const image = new File(['image'], 'image.png', { type: 'image/png' })
	const event = {
		target: { closest: (selector) => selector === '.ProseMirror' ? { editor } : null },
		clipboardData: { files: [image], getData: () => '' },
		preventDefault: jest.fn(),
		stopPropagation: jest.fn(),
	}
	return { description, editor, nodes, transaction, event }
}

describe('image paste in a card description', () => {
	it('uploads through Deck and replaces the placeholder at its current position', async () => {
		const { description, editor, nodes, transaction, event } = imagePasteContext()
		let complete
		description.createAttachment.mockReturnValue(new Promise((resolve) => {
			complete = resolve
		}))

		Description.methods.pasteImages.call(description, event)

		expect(event.preventDefault).toHaveBeenCalledTimes(1)
		expect(event.stopPropagation).toHaveBeenCalledTimes(1)
		expect(editor.commands.setImage).toHaveBeenCalledWith({ src: expect.stringMatching(/^data:image\/png/), alt: 'Uploading image…' })
		const { cardId, formData } = description.createAttachment.mock.calls[0][0]
		expect(cardId).toBe(20)
		expect(formData.get('type')).toBe('file')
		expect(formData.get('file').type).toBe('image/png')
		expect(await formData.get('file').text()).toBe('image')
		await description.uploadPastedImage([...description.imageUploads.values()][0])
		expect(description.createAttachment).toHaveBeenCalledTimes(1)

		// The collaborator moves the image while the upload is pending.
		nodes.set(42, nodes.get(1))
		nodes.delete(1)
		complete({ id: 123, type: 'file' })
		await description.uploadPastedImage.mock.results[0].value

		expect(transaction.setNodeMarkup).toHaveBeenLastCalledWith(42, undefined, {
			src: 'https://cloud.example/apps/deck/cards/20/attachment/file:123',
			alt: expect.stringMatching(/^Pasted-image-.*\.png$/),
		})
		expect(description.imageUploads.size).toBe(0)
	})

	it('leaves normal clipboard text to Text', () => {
		const { description, event } = imagePasteContext()
		event.clipboardData.files = []
		Description.methods.pasteImages.call(description, event)
		expect(event.preventDefault).not.toHaveBeenCalled()
		expect(description.createAttachment).not.toHaveBeenCalled()
	})

	it('leaves spreadsheet pastes to Text', () => {
		const { description, event } = imagePasteContext()
		event.clipboardData.getData = (type) => type === 'text/html' ? '<table><tr><td>Cell</td></tr></table>' : ''
		Description.methods.pasteImages.call(description, event)
		expect(event.preventDefault).not.toHaveBeenCalled()
		expect(description.createAttachment).not.toHaveBeenCalled()
	})

	it('keeps failure attached to the placeholder and retries through Deck', async () => {
		const { description, nodes, event } = imagePasteContext()
		description.createAttachment.mockRejectedValueOnce(new Error('Upload failed'))
		Description.methods.pasteImages.call(description, event)
		await description.uploadPastedImage.mock.results[0].value
		expect(nodes.get(1).attrs.alt).toBe('Image upload failed')
		expect(description.failedImageUploads).toHaveLength(1)

		description.createAttachment.mockResolvedValueOnce({ id: 123, type: 'file' })
		await description.uploadPastedImage(description.failedImageUploads[0])

		expect(description.failedImageUploads).toHaveLength(0)
		expect(nodes.get(1).attrs.src).toBe('https://cloud.example/apps/deck/cards/20/attachment/file:123')
	})

	it('dismisses the failed image and removes its placeholder', async () => {
		const { description, nodes, event } = imagePasteContext()
		description.createAttachment.mockRejectedValueOnce(new Error('Upload failed'))
		Description.methods.pasteImages.call(description, event)
		await description.uploadPastedImage.mock.results[0].value
		Description.methods.dismissImageUpload.call(description, description.failedImageUploads[0])
		expect(description.failedImageUploads).toHaveLength(0)
		expect(description.imageUploads.size).toBe(0)
		expect(nodes.size).toBe(0)
	})

	it('removes a pending placeholder on close without inserting into the next card', async () => {
		const { description, nodes, event, transaction } = imagePasteContext()
		let complete
		description.createAttachment.mockReturnValue(new Promise((resolve) => {
			complete = resolve
		}))
		Description.methods.pasteImages.call(description, event)
		await Description.beforeUnmount.call(description)
		expect(nodes.size).toBe(0)
		description.card = { id: 21 }
		complete({ id: 123, type: 'file' })
		await description.uploadPastedImage.mock.results[0].value
		expect(transaction.setNodeMarkup).not.toHaveBeenCalled()
	})
})
