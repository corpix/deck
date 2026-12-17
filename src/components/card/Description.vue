<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div data-test="description">
		<h5>
			{{ t('deck', 'Description') }}
			<span v-if="!collaborative && descriptionLastEdit && !descriptionSaving">{{ t('deck', '(Unsaved)') }}</span>
			<span v-if="!collaborative && descriptionSaving">{{ t('deck', '(Saving…)') }}</span>
			<a
				v-if="!textAppAvailable"
				:title="t('deck', 'Formatting help')"
				href="https://deck.readthedocs.io/en/latest/Markdown/"
				target="_blank"
				class="icon icon-info" />
			<NcActions v-if="!textAppAvailable && canEdit">
				<NcActionButton v-if="!descriptionEditing" icon="icon-rename" @click="showEditor()">
					{{ t('deck', 'Edit description') }}
				</NcActionButton>
				<NcActionButton v-else icon="icon-toggle" @click="hideEditor()">
					{{ t('deck', 'View description') }}
				</NcActionButton>
			</NcActions>
			<NcActions v-if="canEdit && !!card.id">
				<NcActionButton v-if="descriptionEditing" @click="showAttachmentModal()">
					<template #icon>
						<PaperclipIcon :size="24" decorative />
					</template>
					{{ t('deck', 'Add Attachment') }}
				</NcActionButton>
			</NcActions>
		</h5>

		<div v-if="textAppAvailable" class="description__text">
			<div ref="editor" @paste.capture="pasteImages" />
			<div v-for="upload in failedImageUploads" :key="upload.src" class="description__upload-error">
				<span>{{ t('deck', 'Image upload failed: {name}', { name: upload.file.name }) }}</span>
				<NcButton @click="uploadPastedImage(upload)">
					{{ t('deck', 'Retry') }}
				</NcButton>
				<NcButton @click="dismissImageUpload(upload)">
					{{ t('deck', 'Dismiss') }}
				</NcButton>
			</div>
		</div>
		<template v-else>
			<div
				v-if="!descriptionEditing && hasDescription"
				id="description-preview"
				dir="auto"
				@click="clickedPreview"
				v-html="renderedDescription" />
			<p v-else-if="!descriptionEditing" class="placeholder" @click="showEditor()">
				{{ t('deck', 'Write a description …') }}
			</p>
			<VueEasymde
				v-else
				:key="card.id"
				ref="markdownEditor"
				v-model="description"
				:configs="mdeConfig"
				@initialized="addKeyListeners"
				@update:modelValue="updateDescription"
				@blur="saveDescription" />
		</template>

		<NcModal v-if="modalShow && !!card.id" :title="t('deck', 'Choose attachment')" @close="modalShow = false">
			<div class="modal__content">
				<h3>{{ t('deck', 'Choose attachment') }}</h3>
				<AttachmentList
					:cardId="card.id"
					:selectable="true"
					@selectAttachment="addAttachment" />
			</div>
		</NcModal>
	</div>
</template>

<script>
import { showError, showWarning } from '@nextcloud/dialogs'
import { formatFileSize } from '@nextcloud/files'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { NcActionButton, NcActions, NcButton, NcModal } from '@nextcloud/vue'
import MarkdownIt from 'markdown-it'
import MarkdownItLinkAttributes from 'markdown-it-link-attributes'
import MarkdownItTaskCheckbox from 'markdown-it-task-checkbox'
import { mapActions, mapState } from 'pinia'
import { markRaw } from 'vue'
import VueEasymde from 'vue-easymde'
import PaperclipIcon from 'vue-material-design-icons/Paperclip.vue'
import AttachmentList from './AttachmentList.vue'
import logger from '../../logger.js'
import { useAttachmentStore } from '../../stores/attachment.js'
import { useCardStore } from '../../stores/card.js'
import { useSettingsStore } from '../../stores/settings.js'

const markdownIt = new MarkdownIt({
	linkify: true,
})
markdownIt.use(MarkdownItTaskCheckbox, { disabled: false, idPrefix: 'task-item-', ulClass: 'contains-task-list' })

markdownIt.use(MarkdownItLinkAttributes, {
	attrs: {
		target: '_blank',
		rel: 'noreferrer noopener',
	},
})

export default {
	name: 'Description',
	components: {
		VueEasymde,
		NcActions,
		NcActionButton,
		NcModal,
		NcButton,
		AttachmentList,
		PaperclipIcon,
	},

	props: {
		card: {
			type: Object,
			default: null,
		},

		canEdit: {
			type: Boolean,
			default: true,
		},

		showAttachments: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['change'],
	data() {
		return {
			textAppAvailable: !!window.OCA?.Text?.createCollaborativeEditor,
			editor: null,
			imageUploads: markRaw(new Map()),
			failedImageUploads: [],
			maxUploadSize: loadState('deck', 'maxUploadSize', -1),
			disposed: false,
			keyExitState: 0,
			descriptionOld: '',
			description: '',
			markdownIt: null,
			descriptionEditing: false,
			mdeConfig: {
				autoDownloadFontAwesome: false,
				spellChecker: false,
				autofocus: true,
				autosave: { enabled: false, uniqueId: 'unique' },
				toolbar: false,
				placeholder: t('deck', 'Write a description …'),
				previewImagesInEditor: false,
			},

			descriptionSaveTimeout: null,
			descriptionSaving: false,
			descriptionLastEdit: 0,
			modalShow: false,
		}
	},

	computed: {
		...mapState(useSettingsStore, ['hasCardSaveError']),

		// Only persisted cards can have a collaborative Text session
		collaborative() {
			return this.textAppAvailable && !!this.card?.id
		},

		mimetypeForAttachment() {
			return (mimetype) => {
				const url = OC.MimeType.getIconUrl(mimetype)
				const styles = {
					'background-image': `url("${url}")`,
				}
				return styles
			}
		},

		attachmentUrl() {
			return (attachment) => {
				if (attachment.extendedData.fileid) {
					return generateUrl('/f/' + attachment.extendedData.fileid)
				}
				return generateUrl(`/apps/deck/cards/${attachment.cardId}/attachment/${attachment.id}`)
			}
		},

		attachmentPreview() {
			return (attachment) => (attachment.extendedData.fileid
				? generateUrl(`/core/preview?fileId=${attachment.extendedData.fileid}&x=600&y=600&a=true`)
				: generateUrl(`/apps/deck/cards/${attachment.cardId}/attachment/${attachment.id}`))
		},

		formattedFileSize() {
			return (filesize) => formatFileSize(filesize)
		},

		renderedDescription() {
			return markdownIt.render(this.card.description || '')
		},

		hasDescription() {
			return this.card?.description?.trim?.() !== ''
		},
	},

	watch: {
		card(newCard) {
			if (this.collaborative) {
				return
			}
			if (newCard.description !== this.descriptionOld) {
				clearTimeout(this.descriptionSaveTimeout)
				this.descriptionLastEdit = 0

				this.descriptionOld = newCard.description
				this.description = newCard.description
				showWarning(t('deck', 'The description has been changed by another user.'), { timeout: 3000 })
			}
		},
	},

	mounted() {
		if (!this.collaborative) {
			this.descriptionOld = this.card.description
			this.description = this.card.description
		}
		if (this.textAppAvailable) {
			this.setupEditor()
		}
	},

	async beforeUnmount() {
		this.disposed = true
		await this.destroyEditor()
	},

	methods: {
		...mapActions(useCardStore, {
			updateCardDescInStore: 'updateCardDesc',
			setCardDescriptionInStore: 'setCardDescription',
		}),

		...mapActions(useSettingsStore, ['setHasCardSaveError']),
		...mapActions(useAttachmentStore, ['createAttachment']),

		pasteImages(event) {
			if (!this.collaborative || !this.canEdit || !this.editor || event.defaultPrevented) {
				return
			}
			const target = event.target
			if (target?.closest?.('input, textarea')) {
				return
			}
			const images = Array.from(event.clipboardData?.files ?? []).filter((file) => file.type.startsWith('image/'))
			if (images.length === 0) {
				return
			}
			// Preserve Text's normal handling of tables copied from spreadsheets.
			const html = event.clipboardData.getData('text/html')
			const text = event.clipboardData.getData('text/plain')
			if (/<table[\s>]/i.test(html) || (text.includes('\t') && text.includes('\n'))) {
				return
			}
			// Tiptap attaches the editor instance to its ProseMirror DOM element.
			// Intercept before Text's image-paste handler starts its file-based upload.
			const editor = target?.closest?.('.ProseMirror')?.editor
			event.preventDefault()
			event.stopPropagation()
			if (!editor?.isEditable) {
				showError(t('deck', 'Could not insert the pasted image'))
				return
			}

			for (const image of images) {
				if (this.maxUploadSize > 0 && image.size > this.maxUploadSize) {
					showError(t('deck', 'Maximum file size of {size} exceeded', { size: formatFileSize(this.maxUploadSize) }))
					continue
				}
				const id = Array.from(crypto.getRandomValues(new Uint32Array(2)), (value) => value.toString(16).padStart(8, '0')).join('')
				const extension = image.name.match(/\.([a-z0-9]+)$/i)?.[1] ?? image.type.split('/')[1].split('+')[0]
				const file = new File([image], `Pasted-image-${Date.now()}-${id}.${extension}`, { type: image.type, lastModified: image.lastModified })
				// A small transparent PNG acts as an image node until Deck finishes uploading.
				// The unique source identifies the node even if other collaborators move it.
				const src = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR4nGNgAAIAAAUAAXpeqz8AAAAASUVORK5CYII=#deck-upload-' + id
				if (!editor.commands.setImage({ src, alt: t('deck', 'Uploading image…') })) {
					showError(t('deck', 'Could not insert the pasted image'))
					continue
				}
				const selection = editor.state.selection
				if (!selection.empty) {
					editor.commands.focus(selection.to)
				}
				const upload = markRaw({ src, file, editor, cardId: this.card.id })
				this.imageUploads.set(src, upload)
				this.uploadPastedImage(upload)
			}
		},

		// Find the placeholder in the current document instead of restoring an old
		// cursor position, which may have moved due to typing or collaboration.
		updateImagePlaceholder(upload, attributes) {
			const { editor, src } = upload
			if (editor.isDestroyed) {
				return false
			}
			let position = null
			let image
			editor.state.doc.descendants((node, pos) => {
				if (node.type.name === 'image' && node.attrs.src === src) {
					position = pos
					image = node
					return false
				}
			})
			if (position === null) {
				return false
			}
			const transaction = editor.state.tr
			if (attributes) {
				transaction.setNodeMarkup(position, undefined, { ...image.attrs, ...attributes })
			} else {
				transaction.delete(position, position + image.nodeSize)
			}
			editor.view.dispatch(transaction)
			return true
		},

		async uploadPastedImage(upload) {
			const { src, file, cardId } = upload
			if (upload.uploading || !this.imageUploads.has(src)) {
				return
			}
			upload.uploading = true
			try {
				if (this.failedImageUploads.includes(upload)) {
					this.failedImageUploads = this.failedImageUploads.filter((failed) => failed !== upload)
					this.updateImagePlaceholder(upload, { alt: t('deck', 'Uploading image…') })
				}
				const formData = new FormData()
				formData.append('cardId', cardId)
				formData.append('type', 'file')
				formData.append('file', file)
				const attachment = upload.attachment ??= await this.createAttachment({ cardId, formData })
				if (!this.imageUploads.has(src) || this.disposed || this.card.id !== cardId) {
					return
				}
				// Text's resolver treats absolute same-origin URLs as direct images.
				// The Deck route checks the card permission and serves the original file.
				const url = generateUrl('/apps/deck/cards/{cardId}/attachment/{type}:{id}', {
					cardId,
					type: attachment.type,
					id: attachment.id,
				})
				this.updateImagePlaceholder(upload, { src: new URL(url, window.location.origin).href, alt: file.name })
				this.imageUploads.delete(src)
			} catch (error) {
				logger.error('Error uploading image to card', { error })
				if (this.imageUploads.has(src) && !this.disposed && this.card.id === cardId) {
					this.updateImagePlaceholder(upload, { alt: t('deck', 'Image upload failed') })
					this.failedImageUploads.push(upload)
				}
			} finally {
				upload.uploading = false
			}
		},

		dismissImageUpload(upload) {
			this.updateImagePlaceholder(upload, null)
			this.imageUploads.delete(upload.src)
			this.failedImageUploads = this.failedImageUploads.filter((failed) => failed !== upload)
		},

		async setupEditor() {
			await this.destroyEditor()
			if (this.disposed) {
				return
			}
			const editor = this.collaborative
				? await window.OCA.Text.createCollaborativeEditor({
						context: { type: 'deck_card', id: this.card.id },
						el: this.$refs.editor,
						readOnly: !this.canEdit,
						// Text saves the description itself, the store copy is only kept for display
						onUpdate: ({ markdown }) => {
							this.setCardDescriptionInStore({ cardId: this.card.id, description: markdown })
						},
					})
				: await window.OCA.Text.createMarkdownContentEditor({
						el: this.$refs.editor,
						content: this.card.description,
						readOnly: !this.canEdit,
						onUpdate: ({ markdown }) => {
							if (this.description === markdown) {
								return
							}
							this.description = markdown
							this.updateDescription()
						},
					})
			if (this.disposed) {
				editor.destroy()
				return
			}
			// Text embeds use native private fields and must not be proxied by Vue.
			this.editor = markRaw(editor)
		},

		async destroyEditor() {
			const editor = this.editor
			let removedPlaceholder = false
			for (const upload of this.imageUploads.values()) {
				removedPlaceholder = this.updateImagePlaceholder(upload, null) || removedPlaceholder
			}
			this.imageUploads.clear()
			this.failedImageUploads = []
			this.editor = null
			clearTimeout(this.descriptionSaveTimeout)
			if (!this.collaborative) {
				await this.saveDescription()
			}
			try {
				if (removedPlaceholder && this.collaborative) {
					await editor?.save?.()
				}
			} catch (error) {
				logger.error('Error saving description after cancelling image uploads', { error })
			}
			try {
				editor?.destroy()
			} catch (e) {
				logger.error('Error destroying text editor', { error: e })
			}
		},

		addKeyListeners() {
			this.$refs.markdownEditor.easymde.codemirror.on('keydown', (a, b) => {
				if (this.keyExitState === 0 && (b.key === 'Meta' || b.key === 'Alt')) {
					this.keyExitState = 1
				}
				if (this.keyExitState === 1 && b.key === 'Enter') {
					this.keyExitState = 0
					this.$refs.markdownEditor.easymde.codemirror.off('keydown', undefined)
					this.$refs.markdownEditor.easymde.codemirror.off('keyup', undefined)
					this.hideEditor()
				}
			})
			this.$refs.markdownEditor.easymde.codemirror.on('keyup', (a, b) => {
				if (b.key === 'Meta' || b.key === 'Control') {
					this.keyExitState = 0
				}
			})
		},

		showEditor() {
			if (!this.canEdit) {
				return
			}
			this.descriptionEditing = true
			this.description = this.card.description
		},

		hideEditor() {
			this.$refs.markdownEditor.easymde.codemirror.off('keydown', undefined)
			this.$refs.markdownEditor.easymde.codemirror.off('keyup', undefined)
			this.descriptionEditing = false
		},

		showAttachmentModal() {
			this.modalShow = true
		},

		addAttachment(attachment) {
			const asImage = (attachment.type === 'file' && attachment.extendedData.hasPreview) || attachment.extendedData.mimetype.includes('image')
			// We need to strip those as text does not support rtl yet, so we cannot insert them separately
			const stripRTLO = (text) => text.replaceAll('\u202e', '')
			const fileName = stripRTLO(attachment.extendedData.info.filename) + '.' + stripRTLO(attachment.extendedData.info.extension)
			if (this.editor) {
				this.editor.insertAtCursor(asImage
					? `<a href="${this.attachmentPreview(attachment)}"><img src="${this.attachmentPreview(attachment)}" alt="${attachment.data}" /></a>`
					: `<a href="${this.attachmentPreview(attachment)}">${fileName}</a>`)
			} else {
				const attachmentString = (asImage ? '!' : '') + '[📎 ' + fileName + '](' + this.attachmentPreview(attachment) + ')'
				const descString = this.$refs.markdownEditor.easymde.value()
				const newContent = descString + '\n' + attachmentString
				this.$refs.markdownEditor.easymde.value(newContent)
				this.description = newContent
				this.updateDescription()
			}
			this.modalShow = false
		},

		async clickedPreview(e) {
			if (e.target.getAttribute('type') === 'checkbox') {
				const clickedIndex = [...document.querySelector('#description-preview').querySelectorAll('input')].findIndex((li) => li.id === e.target.id)
				const reg = /\[(X|\s|_|-)\]/ig
				let nth = 0
				const updatedDescription = this.card.description.replace(reg, (match, i, original) => {
					let result = match
					if ('' + nth++ === '' + clickedIndex) {
						if (match.match(/^\[\s\]/i)) {
							result = match.replace(/\[\s\]/i, '[x]')
						}
						if (match.match(/^\[x\]/i)) {
							result = match.replace(/\[x\]/i, '[ ]')
						}
						return result
					}
					return match
				})
				this.description = updatedDescription
				this.descriptionLastEdit = Date.now()
				await this.saveDescription()
			}
		},

		async saveDescription() {
			if (this.descriptionLastEdit === 0 || this.descriptionSaving) {
				return
			}
			this.descriptionSaving = true
			try {
				if (this.card.id !== undefined) {
					await this.updateCardDescInStore({ ...this.card, description: this.description })
				}
				this.$emit('change', this.description)
				this.descriptionLastEdit = 0
				this.descriptionOld = this.description
				this.setHasCardSaveError(false)
			} catch (e) {
				this.setHasCardSaveError(true)
				showWarning(t('deck', 'Could not save description'), { timeout: 2500 })
				logger.error('Could not save description', { error: e })

				// Retry of network error
				if (['ERR_NETWORK', 'ETIMEDOUT'].includes(e.code)) {
					this.setSaveTimeout()
				}
			} finally {
				this.descriptionSaving = false
			}
		},

		updateDescription() {
			this.descriptionLastEdit = Date.now()
			this.setSaveTimeout()
		},

		setSaveTimeout() {
			clearTimeout(this.descriptionSaveTimeout)
			this.descriptionSaveTimeout = setTimeout(async () => {
				await this.saveDescription()
			}, 2500)
		},
	},
}
</script>

<style lang="scss" scoped>
	@use './../../css/markdown.scss' as markdown;

.modal__content {
	width: 25vw;
	min-width: 250px;
	min-height: 120px;
	margin: 20px;
	padding-bottom: 20px;
	display: flex;
	flex-direction: column;

	&:deep(.attachment-list) {
		flex-shrink: 1;
	}
}

.placeholder {
	color: var(--color-text-maxcontrast);
	padding: 2px;
}

#description-preview {
	min-height: 100px;
	width: auto;
	overflow-x: auto;

	&:deep {
		@include markdown.render-markdown;
	}

	&:deep(input) {
		height: auto;
	}

	&:deep(a) {
		text-decoration: underline;
	}
}

h5 {
	border-bottom: 1px solid var(--color-border);
	margin-top: 20px;
	margin-bottom: 5px;
	color: var(--color-text-maxcontrast);

	.icon-info {
		display: inline-block;
		width: 32px;
		height: 16px;
		float: inline-end;
		opacity: .7;
	}

	.icon-attach {
		background-size: 16px;
		float: inline-end;
		margin-top: -14px;
		opacity: .7;
	}

	.icon-toggle, .icon-rename {
		float: inline-end;
		margin-top: -14px;
	}
}

.description__upload-error {
	display: flex;
	align-items: center;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline);
	overflow-wrap: anywhere;
}

.description__text :deep(.ProseMirror) {
	padding-bottom: var(--default-clickable-area);
}

</style>

<style>
@import '~easymde/dist/easymde.min.css';

.vue-easymde, .CodeMirror {
	border: none;
	margin: 0;
	padding: 0;
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	width: 100%;
}

.CodeMirror-placeholder {
	color: var(--color-text-maxcontrast);
}

.CodeMirror-cursor {
	border-inline-start: 1px solid var(--color-main-text);
}

.CodeMirror-selected,
.CodeMirror-line::selection, .CodeMirror-line>span::selection, .CodeMirror-line>span>span::selection {
	background: var(--color-primary-element) !important;
	color: var(--color-primary-element-text) !important;
}

.editor-preview,
.editor-statusbar {
	display: none;
}

#app-sidebar .app-sidebar-header__desc h4 {
	font-size: 12px !important;
}

.vue-easymde .cm-s-easymde .cm-link {
	color: var(--color-main-text);
}

.vue-easymde .cm-s-easymde .cm-string.cm-url,
.vue-easymde .cm-s-easymde .cm-formatting.cm-link,
.vue-easymde .cm-s-easymde .cm-formatting.cm-url,
.vue-easymde .cm-s-easymde .cm-formatting.cm-image {
	color: var(--color-text-maxcontrast);
}

.app-sidebar__tab .description__text .text-menubar {
	top: -10px !important;
	z-index: 1;
}

.modal__card .description__text .text-menubar {
	top: 0;
}
</style>
