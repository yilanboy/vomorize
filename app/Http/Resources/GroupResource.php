<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Group;
use App\Models\Level;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Group
 */
class GroupResource extends JsonResource
{
    private bool $withAdjacentGroups = false;

    private ?int $prevGroupId = null;

    private ?int $nextGroupId = null;

    /**
     * Include previous and next group IDs for detail navigation.
     */
    public function withAdjacentGroups(?int $prevGroupId, ?int $nextGroupId): self
    {
        $this->withAdjacentGroups = true;
        $this->prevGroupId = $prevGroupId;
        $this->nextGroupId = $nextGroupId;

        return $this;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sequence' => $this->sequence,
            'level_id' => $this->whenHas('level_id'),
            'level_name' => $this->whenLoaded('level', static fn (Level $level): string => $level->name),
            'vocabularies_count' => $this->whenCounted(
                'vocabularies',
                static fn (mixed $count): int => (int) $count,
                Group::VOCABULARY_PER_GROUP,
            ),
            'prev_group_id' => $this->when($this->withAdjacentGroups, $this->prevGroupId),
            'next_group_id' => $this->when($this->withAdjacentGroups, $this->nextGroupId),
        ];
    }
}
