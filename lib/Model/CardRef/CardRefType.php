<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Model\CardRef;

use OCA\Deck\BadRequestException;

/**
 * Defines one kind of external artifact that can be attached to a card
 * (e.g. a gitea:commit). Types own the validation of their payload and the
 * derivation of their stable external identity.
 */
interface CardRefType {
	/**
	 * The type id, namespaced like "gitea:commit".
	 */
	public function id(): string;

	/**
	 * Validate and normalize the payload. Unknown fields are dropped.
	 *
	 * @param array $data the raw payload sent by the client
	 * @return array the normalized payload to store
	 * @throws BadRequestException when the payload is invalid
	 */
	public function validate(array $data): array;

	/**
	 * Derive the stable external identity from the url. Two references with
	 * the same (type, external key) on one card are the same reference.
	 *
	 * @throws BadRequestException when the url is not usable for this type
	 */
	public function externalKey(string $url): string;
}
