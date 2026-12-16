<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Deck\Migration;

use Closure;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version11002Date20261217120000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options) {
		$schema = $schemaClosure();

		if (!$schema->hasTable('deck_card_refs')) {
			$table = $schema->createTable('deck_card_refs');
			$table->addColumn('id', 'integer', [
				'autoincrement' => true,
				'notnull' => true,
				'length' => 4,
			]);
			$table->addColumn('card_id', 'integer', [
				'notnull' => true,
				'length' => 8,
				'default' => 0,
			]);
			$table->addColumn('type', 'string', [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('external_key', 'string', [
				'notnull' => true,
				'length' => 512,
			]);
			$table->addColumn('url', 'string', [
				'notnull' => true,
				'length' => 512,
			]);
			$table->addColumn('data', 'text', [
				'notnull' => true,
			]);
			$table->addColumn('created_at', 'integer', [
				'notnull' => true,
				'length' => 8,
				'default' => 0,
			]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['card_id', 'type', 'external_key'], 'deck_card_refs_uidx');
			$table->addIndex(['card_id'], 'deck_card_refs_idx_c');
			$table->addIndex(['type', 'external_key'], 'deck_card_refs_idx_t');
		}

		return $schema;
	}
}
