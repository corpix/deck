<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Tests\Unit\Db;

use OCA\Deck\Db\CardRef;
use PHPUnit\Framework\TestCase;

class CardRefTest extends TestCase {
	public function testIsJsonSerializable(): void {
		// Without this interface json_encode ignores jsonSerialize() and
		// falls back to public properties, leaving only the id.
		$this->assertInstanceOf(\JsonSerializable::class, new CardRef());
	}

	public function testJsonEncodeCarriesFullRef(): void {
		$cardRef = new CardRef();
		$cardRef->setId(6);
		$cardRef->setCardId(550);
		$cardRef->setType('gitea:commit');
		$cardRef->setUrl('https://git.example.com/owner/repo/commit/aaaa');
		$cardRef->setExternalKey('owner/repo/commit/aaaa');
		$cardRef->setData(json_encode([
			'sha' => 'aaaa',
			'message' => 'INFRA-550: testing integration',
			'authorName' => 'Alice',
			'authoredAt' => 1797481354,
		]));
		$cardRef->setCreatedAt(1797481354);

		$decoded = json_decode(json_encode($cardRef), true);

		$this->assertSame(6, $decoded['id']);
		$this->assertSame(550, $decoded['cardId']);
		$this->assertSame('gitea:commit', $decoded['type']);
		$this->assertSame('https://git.example.com/owner/repo/commit/aaaa', $decoded['url']);
		$this->assertSame('aaaa', $decoded['data']['sha']);
		$this->assertSame('INFRA-550: testing integration', $decoded['data']['message']);
		$this->assertSame('Alice', $decoded['data']['authorName']);
		$this->assertSame(1797481354, $decoded['data']['authoredAt']);
	}

	public function testMalformedDataPayloadBecomesEmptyArray(): void {
		$cardRef = new CardRef();
		$cardRef->setId(1);
		$cardRef->setData('not json');

		$decoded = json_decode(json_encode($cardRef), true);

		$this->assertSame([], $decoded['data']);
	}
}
