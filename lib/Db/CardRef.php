<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Db;

use OCP\AppFramework\Db\Entity;

/**
 * An external artifact attached to a card, e.g. a gitea:commit.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method int getCardId()
 * @method void setCardId(int $cardId)
 * @method string getType()
 * @method void setType(string $type)
 * @method string getExternalKey()
 * @method void setExternalKey(string $externalKey)
 * @method string getUrl()
 * @method void setUrl(string $url)
 * @method string getData()
 * @method void setData(string $data)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class CardRef extends Entity {
	protected $cardId;
	protected $type;
	protected $externalKey;
	protected $url;
	protected $data;
	protected $createdAt;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('cardId', 'integer');
		$this->addType('createdAt', 'integer');
	}

	public function jsonSerialize(): array {
		$serialized = parent::jsonSerialize();
		$decoded = json_decode($serialized['data'] ?? '{}', true);
		$serialized['data'] = is_array($decoded) ? $decoded : [];

		return $serialized;
	}
}
