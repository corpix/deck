<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Model;

/**
 * Board keys are short, stable, human readable identifiers generated at board
 * creation (e.g. QUEUE). Together with the card id they form card keys like
 * QUEUE-42 which are used for search, URLs and integrations.
 */
class BoardKey {
	public const MAX_LENGTH = 16;
	public const FALLBACK = 'BOARD';

	private const KEY_TERM_REGEX = '/^([\p{L}\p{N}]+)-(\d+)$/u';

	/**
	 * Uppercase the key and strip everything that is not a letter or number.
	 */
	public static function normalize(string $key): string {
		$normalized = mb_strtoupper($key);
		$normalized = preg_replace('/[^\p{L}\p{N}]/u', '', $normalized) ?? '';

		return mb_substr($normalized, 0, self::MAX_LENGTH);
	}

	/**
	 * Derive a key from a board title, falling back when the title has no
	 * letters or numbers at all.
	 */
	public static function slugify(string $title): string {
		$slug = self::normalize($title);

		return $slug === '' ? self::FALLBACK : $slug;
	}

	/**
	 * Whether the term looks like a card key (NAME-123).
	 */
	public static function isCardKey(string $term): bool {
		return self::cardIdFromKey($term) !== null;
	}

	/**
	 * The card id of a card key like QUEUE-42, null for anything else.
	 */
	public static function cardIdFromKey(string $key): ?int {
		if (preg_match(self::KEY_TERM_REGEX, $key, $matches) !== 1) {
			return null;
		}

		return (int)$matches[2];
	}

	/**
	 * The board key part of a card key like QUEUE-42, null for anything else.
	 */
	public static function boardKeyFromCardKey(string $key): ?string {
		if (preg_match(self::KEY_TERM_REGEX, $key, $matches) !== 1) {
			return null;
		}

		return mb_strtoupper($matches[1]);
	}

	/**
	 * The full card key of a card on a board with the given board key.
	 */
	public static function cardKey(string $boardKey, int $cardId): string {
		return $boardKey . '-' . $cardId;
	}
}
