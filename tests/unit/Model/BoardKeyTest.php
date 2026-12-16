<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Model;

use PHPUnit\Framework\TestCase;

class BoardKeyTest extends TestCase {
	public static function dataNormalize(): array {
		return [
			['MYBOARD', 'MyBoard'],
			['MYBOARD', 'my board'],
			['MYKEY2', 'my key 2'],
			['MYKEY', 'my-key'],
			['ЗАДАЧИ', 'задачи'],
			['AAAAAAAAAAAAAAAA', str_repeat('a', 40) . 'b'], // capped at MAX_LENGTH
			['', '!!!'],
		];
	}

	/** @dataProvider dataNormalize */
	public function testNormalize(string $expected, string $input): void {
		$this->assertEquals($expected, BoardKey::normalize($input));
	}

	public function testNormalizeCapsLength(): void {
		$this->assertEquals(BoardKey::MAX_LENGTH, mb_strlen(BoardKey::normalize(str_repeat('a', 100))));
	}

	public static function dataSlugify(): array {
		return [
			['MYBOARD', 'My Board'],
			[BoardKey::FALLBACK, '!!!'],
			[BoardKey::FALLBACK, '😀😀😀'],
		];
	}

	/** @dataProvider dataSlugify */
	public function testSlugify(string $expected, string $title): void {
		$this->assertEquals($expected, BoardKey::slugify($title));
	}

	public function testIsCardKey() {
		$this->assertTrue(BoardKey::isCardKey('QUEUE-42'));
		$this->assertTrue(BoardKey::isCardKey('queue-42'));
		$this->assertTrue(BoardKey::isCardKey('ЗАДАЧИ-7'));
		$this->assertFalse(BoardKey::isCardKey('QUEUE'));
		$this->assertFalse(BoardKey::isCardKey('42'));
		$this->assertFalse(BoardKey::isCardKey('QUEUE-'));
	}

	public function testCardIdFromKey() {
		$this->assertSame(42, BoardKey::cardIdFromKey('QUEUE-42'));
		$this->assertSame(42, BoardKey::cardIdFromKey('queue-42'));
		$this->assertNull(BoardKey::cardIdFromKey('QUEUE'));
	}

	public function testBoardKeyFromCardKey() {
		$this->assertSame('QUEUE', BoardKey::boardKeyFromCardKey('QUEUE-42'));
		$this->assertSame('QUEUE', BoardKey::boardKeyFromCardKey('queue-42'));
		$this->assertNull(BoardKey::boardKeyFromCardKey('QUEUE'));
	}

	public function testCardKey() {
		$this->assertSame('QUEUE-42', BoardKey::cardKey('QUEUE', 42));
	}
}
