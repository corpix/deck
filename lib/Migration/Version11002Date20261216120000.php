<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Migration;

use Closure;
use OCA\Deck\Model\BoardKey;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use OCP\Server;

class Version11002Date20261216120000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('deck_boards')) {
			return null;
		}

		$table = $schema->getTable('deck_boards');
		if (!$table->hasColumn('key')) {
			$table->addColumn('key', 'string', [
				'notnull' => false,
				'length' => BoardKey::MAX_LENGTH,
				'default' => null,
			]);
		}

		if (!$table->hasIndex('deck_boards_key_idx')) {
			$table->addUniqueIndex(['key'], 'deck_boards_key_idx');
		}

		return $schema;
	}

	/**
	 * Backfill every existing board with a unique key derived from its title.
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$connection = Server::get(IDBConnection::class);

		$select = $connection->getQueryBuilder();
		$select->select('id', 'title')
			->from('deck_boards');
		$result = $select->executeQuery();

		$used = [];
		$updates = [];
		while ($row = $result->fetch()) {
			$key = BoardKey::slugify((string)$row['title']);
			$base = $key;
			$suffix = 2;
			while (isset($used[$key])) {
				// Numbers are appended without a dash: dashes would make the
				// resulting key unparseable as NAME-N
				$key = mb_substr($base, 0, BoardKey::MAX_LENGTH - strlen((string)$suffix)) . $suffix;
				$suffix++;
			}
			$used[$key] = true;
			$updates[(int)$row['id']] = $key;
		}
		$result->closeCursor();

		foreach ($updates as $boardId => $key) {
			$update = $connection->getQueryBuilder();
			$update->update('deck_boards')
				->set('key', $update->createNamedParameter($key))
				->where($update->expr()->eq('id', $update->createNamedParameter($boardId)));
			$update->executeStatement();
		}

		$output->info('Assigned card keys to ' . count($updates) . ' boards');
	}
}
