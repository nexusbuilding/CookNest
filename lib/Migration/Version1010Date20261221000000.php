<?php

declare(strict_types=1);

namespace OCA\CookNest\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Saved conversations with the kitchen assistant. */
final class Version1010Date20261221000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        if (!$schema->hasTable('cooknest_chats')) {
            $table = $schema->createTable('cooknest_chats');
            $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
            $table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
            $table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 200]);
            $table->addColumn('recipe_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
            $table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
            $table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['user_id', 'updated_at'], 'cn_chats_user_upd');
            $table->addIndex(['user_id', 'recipe_id'], 'cn_chats_user_rec');
        }
        if (!$schema->hasTable('cooknest_chat_msgs')) {
            $table = $schema->createTable('cooknest_chat_msgs');
            $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
            $table->addColumn('chat_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
            $table->addColumn('role', Types::STRING, ['notnull' => true, 'length' => 16]);
            $table->addColumn('text', Types::TEXT, ['notnull' => false]);
            $table->addColumn('payload', Types::TEXT, ['notnull' => false]);
            $table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['chat_id'], 'cn_chat_msgs_chat');
        }
        return $schema;
    }
}
