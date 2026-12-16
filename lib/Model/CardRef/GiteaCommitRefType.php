<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Model\CardRef;

use OCA\Deck\BadRequestException;

class GiteaCommitRefType implements CardRefType {
	public const TYPE_ID = 'gitea:commit';
	private const MESSAGE_MAX_LENGTH = 10000;
	private const SHA_REGEX = '/^[0-9a-f]{7,64}$/i';

	#[\Override]
	public function id(): string {
		return self::TYPE_ID;
	}

	#[\Override]
	public function validate(array $data): array {
		$sha = strtolower(trim((string)($data['sha'] ?? '')));
		if (preg_match(self::SHA_REGEX, $sha) !== 1) {
			throw new BadRequestException('sha must be a commit hash of 7 to 64 hex characters.');
		}

		$message = trim((string)($data['message'] ?? ''));
		if ($message === '') {
			throw new BadRequestException('message is required.');
		}
		$message = mb_substr($message, 0, self::MESSAGE_MAX_LENGTH);

		$authorName = trim((string)($data['authorName'] ?? ''));
		if ($authorName === '' || mb_strlen($authorName) > 255) {
			throw new BadRequestException('authorName is required and must not exceed 255 characters.');
		}

		$authorEmail = trim((string)($data['authorEmail'] ?? ''));
		if ($authorEmail !== '') {
			if (mb_strlen($authorEmail) > 255 || filter_var($authorEmail, FILTER_VALIDATE_EMAIL) === false) {
				throw new BadRequestException('authorEmail must be a valid email address.');
			}
		}

		$authoredAt = $data['authoredAt'] ?? null;
		if (!is_int($authoredAt) && !(is_string($authoredAt) && ctype_digit($authoredAt))) {
			throw new BadRequestException('authoredAt must be a unix timestamp.');
		}
		$authoredAt = (int)$authoredAt;

		return [
			'sha' => $sha,
			'message' => $message,
			'authorName' => $authorName,
			'authorEmail' => $authorEmail === '' ? null : $authorEmail,
			'authoredAt' => $authoredAt,
		];
	}

	#[\Override]
	public function externalKey(string $url): string {
		$parts = parse_url($url);
		if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
			throw new BadRequestException('url must be an absolute http(s) link.');
		}

		$scheme = strtolower($parts['scheme']);
		$host = strtolower($parts['host']);
		$port = isset($parts['port']) ? ':' . $parts['port'] : '';
		$path = rtrim($parts['path'] ?? '', '/');

		return $scheme . '://' . $host . $port . $path;
	}
}
