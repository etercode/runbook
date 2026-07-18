<?php

namespace App\Presenter;

use App\Entity\Todo;

/**
 * Builds the public JSON shape of personal todos.
 */
class TodoPresenter
{
    /**
     * @param list<Todo> $todos
     *
     * @return list<array<string, mixed>>
     */
    public function list(array $todos): array
    {
        return array_map($this->one(...), $todos);
    }

    /**
     * @return array<string, mixed>
     */
    public function one(Todo $todo): array
    {
        return [
            'id' => $todo->getId(),
            'name' => $todo->getName(),
            'description' => $todo->getDescription(),
            'status' => $todo->getStatus(),
            'createdAt' => $todo->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'updatedAt' => $todo->getUpdatedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }
}
