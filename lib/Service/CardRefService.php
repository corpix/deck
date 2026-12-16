<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Service;

use OCA\Deck\Activity\ActivityManager;
use OCA\Deck\BadRequestException;
use OCA\Deck\Db\Acl;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\CardRef;
use OCA\Deck\Db\CardRefMapper;
use OCA\Deck\Db\ChangeHelper;
use OCA\Deck\Model\CardRef\CardRefTypeRegistry;
use OCA\Deck\NoPermissionException;
use OCA\Deck\StatusException;
use OCP\AppFramework\Db\DoesNotExistException;

class CardRefService {
	public function __construct(
		private CardRefMapper $cardRefMapper,
		private CardMapper $cardMapper,
		private PermissionService $permissionService,
		private BoardService $boardService,
		private ChangeHelper $changeHelper,
		private ActivityManager $activityManager,
		private CardRefTypeRegistry $typeRegistry,
	) {
	}

	/**
	 * @return CardRef[]
	 * @throws NoPermissionException when the user may not read the card
	 */
	public function findAll(int $cardId, ?string $type = null, ?int $limit = null, ?int $offset = null): array {
		$this->permissionService->checkPermission($this->cardMapper, $cardId, Acl::PERMISSION_READ);

		return $this->cardRefMapper->findAllForCard($cardId, $type, $limit, $offset);
	}

	/**
	 * Attach an external reference to a card. Attaching the same reference
	 * (same type and external identity) twice is idempotent and returns the
	 * existing reference.
	 *
	 * @param array $data the type-specific payload
	 * @throws NoPermissionException when the user may not edit the card
	 * @throws StatusException when the card or its board is archived
	 * @throws BadRequestException on unknown type or invalid url/payload
	 */
	public function attach(int $cardId, string $typeId, string $url, array $data): CardRef {
		$type = $this->typeRegistry->get($typeId);
		if ($type === null) {
			throw new BadRequestException('Unknown reference type.');
		}

		$this->permissionService->checkPermission($this->cardMapper, $cardId, Acl::PERMISSION_EDIT);

		if ($this->boardService->isArchived($this->cardMapper, $cardId)) {
			throw new StatusException('Operation not allowed. This board is archived.');
		}
		$card = $this->cardMapper->find($cardId);
		if ($card->getArchived()) {
			throw new StatusException('Operation not allowed. This card is archived.');
		}

		$url = trim($url);
		if ($url === '' || mb_strlen($url) > 512 || !preg_match('#^https?://#i', $url)) {
			throw new BadRequestException('url must be an http(s) link of at most 512 characters.');
		}
		$normalizedData = $type->validate($data);
		$externalKey = $type->externalKey($url);

		$existing = $this->cardRefMapper->findOnCard($cardId, $typeId, $externalKey);
		if ($existing !== null) {
			return $existing;
		}

		$ref = new CardRef();
		$ref->setCardId($cardId);
		$ref->setType($typeId);
		$ref->setExternalKey($externalKey);
		$ref->setUrl($url);
		$ref->setData(json_encode($normalizedData, JSON_THROW_ON_ERROR));
		$ref->setCreatedAt(time());
		$this->cardRefMapper->insert($ref);

		$this->changeHelper->cardChanged($cardId);
		$this->activityManager->triggerEvent(ActivityManager::DECK_OBJECT_CARD, $card, ActivityManager::SUBJECT_CARD_UPDATE);

		return $ref;
	}

	/**
	 * Remove a reference from a card.
	 *
	 * @throws NoPermissionException when the user may not edit the card
	 * @throws StatusException when the card or its board is archived
	 * @throws DoesNotExistException when the reference does not exist on the card
	 */
	public function remove(int $cardId, int $refId): void {
		$this->permissionService->checkPermission($this->cardMapper, $cardId, Acl::PERMISSION_EDIT);

		if ($this->boardService->isArchived($this->cardMapper, $cardId)) {
			throw new StatusException('Operation not allowed. This board is archived.');
		}
		$card = $this->cardMapper->find($cardId);
		if ($card->getArchived()) {
			throw new StatusException('Operation not allowed. This card is archived.');
		}

		if ($this->cardRefMapper->deleteForCard($refId, $cardId) === 0) {
			throw new DoesNotExistException('Reference not found');
		}

		$this->changeHelper->cardChanged($cardId);
		$this->activityManager->triggerEvent(ActivityManager::DECK_OBJECT_CARD, $card, ActivityManager::SUBJECT_CARD_UPDATE);
	}
}
