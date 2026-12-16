<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Model\CardRef;

/**
 * The set of external reference types cards can carry. Add a new type by
 * implementing CardRefType and registering it here — no schema change and no
 * new endpoints are needed.
 */
class CardRefTypeRegistry {
	/** @var array<string, CardRefType> */
	private array $types;

	public function __construct() {
		$giteaCommit = new GiteaCommitRefType();
		$this->types = [
			$giteaCommit->id() => $giteaCommit,
		];
	}

	public function has(string $typeId): bool {
		return isset($this->types[$typeId]);
	}

	public function get(string $typeId): ?CardRefType {
		return $this->types[$typeId] ?? null;
	}
}
