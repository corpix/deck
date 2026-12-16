<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Model\CardRef;

use OCA\Deck\BadRequestException;
use PHPUnit\Framework\TestCase;

class GiteaCommitRefTypeTest extends TestCase {
	private GiteaCommitRefType $type;

	public function setUp(): void {
		parent::setUp();
		$this->type = new GiteaCommitRefType();
	}

	public function testTypeId(): void {
		$this->assertEquals('gitea:commit', $this->type->id());
	}

	public function testValidateNormalizesPayload(): void {
		$normalized = $this->type->validate([
			'sha' => 'ABCDEF0123456789ABCDEF0123456789ABCDEF01',
			'message' => '  fix: something  ',
			'authorName' => ' Jane Doe ',
			'authorEmail' => '',
			'authoredAt' => '1700000000',
			'unknownField' => 'dropped',
		]);

		$this->assertEquals([
			'sha' => 'abcdef0123456789abcdef0123456789abcdef01',
			'message' => 'fix: something',
			'authorName' => 'Jane Doe',
			'authorEmail' => null,
			'authoredAt' => 1700000000,
		], $normalized);
	}

	public static function dataInvalidPayloads(): array {
		$valid = [
			'sha' => 'abcdef0123456',
			'message' => 'fix',
			'authorName' => 'Jane',
			'authoredAt' => 1700000000,
		];

		return [
			'sha too short' => [['sha' => 'abc', 'message' => 'm', 'authorName' => 'a', 'authoredAt' => 1]],
			'sha not hex' => [['sha' => 'zzzzzzz', 'message' => 'm', 'authorName' => 'a', 'authoredAt' => 1]],
			'message missing' => [['sha' => 'abcdef0', 'authorName' => 'a', 'authoredAt' => 1]],
			'authorName missing' => [['sha' => 'abcdef0', 'message' => 'm', 'authoredAt' => 1]],
			'authorName too long' => [['sha' => 'abcdef0', 'message' => 'm', 'authorName' => str_repeat('a', 256), 'authoredAt' => 1]],
			'authorEmail invalid' => [['sha' => 'abcdef0', 'message' => 'm', 'authorName' => 'a', 'authorEmail' => 'nope', 'authoredAt' => 1]],
			'authoredAt missing' => [['sha' => 'abcdef0', 'message' => 'm', 'authorName' => 'a']],
			'authoredAt not a number' => [['sha' => 'abcdef0', 'message' => 'm', 'authorName' => 'a', 'authoredAt' => 'yesterday']],
		];
	}

	/** @dataProvider dataInvalidPayloads */
	public function testValidateRejectsInvalidPayloads(array $data): void {
		$this->expectException(BadRequestException::class);
		$this->type->validate($data);
	}

	public function testValidateKeepsValidEmail(): void {
		$normalized = $this->type->validate([
			'sha' => 'abcdef0',
			'message' => 'm',
			'authorName' => 'a',
			'authorEmail' => 'jane@example.com',
			'authoredAt' => 1700000000,
		]);
		$this->assertEquals('jane@example.com', $normalized['authorEmail']);
	}

	public function testValidateTruncatesLongMessage(): void {
		$normalized = $this->type->validate([
			'sha' => 'abcdef0',
			'message' => str_repeat('x', 20000),
			'authorName' => 'a',
			'authoredAt' => 1700000000,
		]);
		$this->assertEquals(10000, mb_strlen($normalized['message']));
	}

	public function testExternalKeyNormalizesUrl(): void {
		$this->assertEquals(
			'https://git.example.com/owner/repo/commit/abcdef0',
			$this->type->externalKey('https://Git.Example.com/owner/repo/commit/abcdef0/')
		);
	}

	public function testExternalKeyKeepsPortAndCaseOfPath(): void {
		$this->assertEquals(
			'http://localhost:3000/Owner/Repo/commit/ABC',
			$this->type->externalKey('http://LOCALHOST:3000/Owner/Repo/commit/ABC')
		);
	}

	public function testExternalKeyRejectsRelativeUrl(): void {
		$this->expectException(BadRequestException::class);
		$this->type->externalKey('/owner/repo/commit/abc');
	}
}
