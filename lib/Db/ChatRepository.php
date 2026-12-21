<?php

declare(strict_types=1);

namespace OCA\CookNest\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** Stores kitchen assistant conversations per user. */
final class ChatRepository extends AbstractRepository {
    public function __construct(IDBConnection $db) {
        parent::__construct($db);
    }

    public function create(string $userId, string $title, ?int $recipeId): int {
        $now = time();
        return $this->insert('cooknest_chats', [
            'user_id' => $userId,
            'title' => mb_substr(trim($title) !== '' ? trim($title) : 'Chat', 0, 200),
            'recipe_id' => $recipeId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @param array<string, mixed> $payload */
    public function addMessage(int $chatId, string $role, string $text, array $payload = []): int {
        $id = $this->insert('cooknest_chat_msgs', [
            'chat_id' => $chatId,
            'role' => $role === 'assistant' ? 'assistant' : 'user',
            'text' => $text,
            'payload' => $payload === [] ? null : $this->encode($payload),
            'created_at' => time(),
        ]);
        $this->update('cooknest_chats', $chatId, ['updated_at' => time()]);
        return $id;
    }

    /** @param array<string, mixed> $payload */
    public function updatePayload(int $messageId, int $chatId, array $payload): void {
        $qb = $this->db->getQueryBuilder();
        $qb->update('cooknest_chat_msgs')
            ->set('payload', $qb->createNamedParameter($this->encode($payload)))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($messageId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('chat_id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }

    /** @return array<string, mixed>|null */
    public function find(int $chatId, string $userId): ?array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from('cooknest_chats')
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
        $row = $this->fetchOne($qb);
        return $row === null ? null : $this->mapChat($row);
    }

    /** @return list<array<string, mixed>> */
    public function list(string $userId, ?int $recipeId = null, int $limit = 100): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from('cooknest_chats')
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
            ->orderBy('updated_at', 'DESC')
            ->addOrderBy('id', 'DESC')
            ->setMaxResults($limit);
        if ($recipeId !== null) {
            $qb->andWhere($qb->expr()->eq('recipe_id', $qb->createNamedParameter($recipeId, IQueryBuilder::PARAM_INT)));
        }
        return array_map(fn (array $row): array => $this->mapChat($row), $this->fetchAll($qb));
    }

    /** @return list<array<string, mixed>> */
    public function messages(int $chatId): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from('cooknest_chat_msgs')
            ->where($qb->expr()->eq('chat_id', $qb->createNamedParameter($chatId, IQueryBuilder::PARAM_INT)))
            ->orderBy('id', 'ASC');
        return array_map(fn (array $row): array => [
            'id' => (int)$row['id'],
            'role' => (string)$row['role'],
            'text' => (string)($row['text'] ?? ''),
            'payload' => $this->decode($row['payload'] ?? null, []),
            'createdAt' => (int)$row['created_at'],
        ], $this->fetchAll($qb));
    }

    public function rename(int $chatId, string $title): void {
        $this->update('cooknest_chats', $chatId, ['title' => mb_substr(trim($title), 0, 200)]);
    }

    public function delete(int $chatId): void {
        $this->deleteBy('cooknest_chat_msgs', 'chat_id', $chatId);
        $this->deleteBy('cooknest_chats', 'id', $chatId);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function mapChat(array $row): array {
        return [
            'id' => (int)$row['id'],
            'title' => (string)$row['title'],
            'recipeId' => $row['recipe_id'] !== null ? (int)$row['recipe_id'] : null,
            'createdAt' => (int)$row['created_at'],
            'updatedAt' => (int)$row['updated_at'],
        ];
    }
}
