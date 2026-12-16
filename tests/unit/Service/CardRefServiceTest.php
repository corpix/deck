<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CardRefServiceTest extends TestCase {
	private CardRefMapper|MockObject $cardRefMapper;
	private CardMapper|MockObject $cardMapper;
	private PermissionService|MockObject $permissionService;
	private BoardService|MockObject $boardService;
	private ChangeHelper|MockObject $changeHelper;
	private ActivityManager|MockObject $activityManager;
	private CardRefService $service;

	private const PAYLOAD = [
		'sha' => 'abcdef0123456',
		'message' => 'fix: something',
		'authorName' => 'Jane',
		'authoredAt' => 1700000000,
	];
	private const URL = 'https://git.example.com/owner/repo/commit/abcdef0123456';

	public function setUp(): void {
		parent::setUp();

		$this->cardRefMapper = $this->createMock(CardRefMapper::class);
		$this->cardMapper = $this->createMock(CardMapper::class);
		$this->permissionService = $this->createMock(PermissionService::class);
		$this->boardService = $this->createMock(BoardService::class);
		$this->changeHelper = $this->createMock(ChangeHelper::class);
		$this->activityManager = $this->createMock(ActivityManager::class);

		$this->service = new CardRefService(
			$this->cardRefMapper,
			$this->cardMapper,
			$this->permissionService,
			$this->boardService,
			$this->changeHelper,
			$this->activityManager,
			new CardRefTypeRegistry(),
		);
	}

	private function card(): Card {
		$card = new Card();
		$card->setId(42);
		$card->setTitle('Card title');
		$card->setArchived(false);
		return $card;
	}

	public function testFindAllChecksReadPermission(): void {
		$this->permissionService->expects($this->once())
			->method('checkPermission')
			->with($this->cardMapper, 42, Acl::PERMISSION_READ);
		$this->cardRefMapper->expects($this->once())
			->method('findAllForCard')
			->with(42, 'gitea:commit', 50, 10)
			->willReturn([]);

		$this->assertEquals([], $this->service->findAll(42, 'gitea:commit', 50, 10));
	}

	public function testAttachInsertsNormalizedReference(): void {
		$this->permissionService->method('checkPermission');
		$this->boardService->method('isArchived')->willReturn(false);
		$this->cardMapper->method('find')->willReturn($this->card());
		$this->cardRefMapper->method('findOnCard')->willReturn(null);

		$captured = null;
		$this->cardRefMapper->expects($this->once())
			->method('insert')
			->willReturnCallback(function (CardRef $ref) use (&$captured) {
				$captured = $ref;
				return $ref;
			});
		$this->changeHelper->expects($this->once())->method('cardChanged')->with(42);

		$ref = $this->service->attach(42, 'gitea:commit', self::URL . '/', self::PAYLOAD);

		$this->assertEquals(42, $ref->getCardId());
		$this->assertEquals('gitea:commit', $ref->getType());
		// external key is the normalized url (trailing slash stripped)
		$this->assertEquals(self::URL, $ref->getExternalKey());
		$this->assertEquals(self::URL . '/', $ref->getUrl());
		$this->assertEquals($this::PAYLOAD['sha'], json_decode($ref->getData(), true)['sha']);
		$this->assertNotNull($ref->getCreatedAt());
		$this->assertNotNull($captured);
	}

	public function testAttachIsIdempotent() {
		$existing = new CardRef();
		$existing->setId(7);
		$this->permissionService->method('checkPermission');
		$this->boardService->method('isArchived')->willReturn(false);
		$this->cardMapper->method('find')->willReturn($this->card());
		$this->cardRefMapper->method('findOnCard')->willReturn($existing);
		$this->cardRefMapper->expects($this->never())->method('insert');
		$this->changeHelper->expects($this->never())->method('cardChanged');

		$this->assertSame($existing, $this->service->attach(42, 'gitea:commit', self::URL, self::PAYLOAD));
	}

	public function testAttachRejectsUnknownType() {
		$this->expectException(BadRequestException::class);
		$this->service->attach(42, 'jenkins:build', self::URL, self::PAYLOAD);
	}

	public function testAttachRejectsInvalidUrl() {
		$this->permissionService->method('checkPermission');
		$this->boardService->method('isArchived')->willReturn(false);
		$this->cardMapper->method('find')->willReturn($this->card());

		$this->expectException(BadRequestException::class);
		$this->service->attach(42, 'gitea:commit', 'ftp://nope', self::PAYLOAD);
	}

	public function testAttachRejectsInvalidPayload() {
		$this->permissionService->method('checkPermission');
		$this->boardService->method('isArchived')->willReturn(false);
		$this->cardMapper->method('find')->willReturn($this->card());

		$this->expectException(BadRequestException::class);
		$this->service->attach(42, 'gitea:commit', self::URL, ['sha' => 'nope']);
	}

	public function testAttachPermissionDenied() {
		$this->permissionService->method('checkPermission')
			->willThrowException(new NoPermissionException('Permission denied'));

		$this->expectException(NoPermissionException::class);
		$this->service->attach(42, 'gitea:commit', self::URL, self::PAYLOAD);
	}

	public function testAttachArchivedBoard() {
		$this->permissionService->method('checkPermission');
		$this->boardService->method('isArchived')->willReturn(true);

		$this->expectException(StatusException::class);
		$this->service->attach(42, 'gitea:commit', self::URL, self::PAYLOAD);
	}

	public function testRemoveDeletesScopedToCard() {
		$this->permissionService->method('checkPermission');
		$this->boardService->method('isArchived')->willReturn(false);
		$this->cardMapper->method('find')->willReturn($this->card());
		$this->cardRefMapper->expects($this->once())
			->method('deleteForCard')
			->with(7, 42)
			->willReturn(1);
		$this->changeHelper->expects($this->once())->method('cardChanged')->with(42);

		$this->service->remove(42, 7);
	}

	public function testRemoveUnknownRef() {
		$this->permissionService->method('checkPermission');
		$this->boardService->method('isArchived')->willReturn(false);
		$this->cardMapper->method('find')->willReturn($this->card());
		$this->cardRefMapper->method('deleteForCard')->willReturn(0);

		$this->expectException(DoesNotExistException::class);
		$this->service->remove(42, 7);
	}
}
