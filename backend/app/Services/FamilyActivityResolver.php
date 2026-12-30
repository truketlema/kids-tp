<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Child;
use App\Models\Commitment;
use App\Models\Family;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FamilyActivityResolver
{
    /**
     * @param  list<array{id: int, tp_override: int}>  $assignments
     * @return list<array{activity: Commitment, tp_override: int, was_assigned: bool}>
     */
    public function assignMany(
        Family $family,
        Child $child,
        User $actor,
        array $assignments,
        bool $notify = true,
    ): array {
        return DB::transaction(function () use ($family, $child, $actor, $assignments, $notify) {
            $sourceIds = collect($assignments)->pluck('id')->map(fn ($id) => (int) $id)->unique()->values();
            $sources = Commitment::query()
                ->with('category')
                ->lockForUpdate()
                ->whereIn('id', $sourceIds)
                ->get()
                ->keyBy('id');

            $catalogCategories = [];

            foreach ($assignments as $assignment) {
                $source = $sources->get((int) $assignment['id']);

                if (! $source) {
                    throw new InvalidArgumentException('This activity was not found in your family.');
                }

                if ($source->family_id === $family->id) {
                    continue;
                }

                if ($source->family_id !== null || ! $source->category || $source->category->family_id !== null) {
                    throw new InvalidArgumentException('This activity was not found in your family.');
                }

                $catalogCategories[$source->category->id] = $source->category;
            }

            foreach ($catalogCategories as $category) {
                $this->familyCategory($category, $family);
            }

            $familyCopies = Commitment::query()
                ->where('family_id', $family->id)
                ->whereIn('source_commitment_id', $sourceIds)
                ->get()
                ->keyBy('source_commitment_id');

            $resolved = [];

            foreach ($assignments as $assignment) {
                $source = $sources->get((int) $assignment['id']);
                $activity = $source->family_id === $family->id
                    ? $source
                    : $familyCopies->get($source->id);

                if (! $activity) {
                    $activity = $this->familyActivity($source, $family);
                }

                if (! $activity) {
                    throw new InvalidArgumentException('This activity was not found in your family.');
                }

                $resolved[] = [
                    'activity' => $activity,
                    'tp_override' => (int) $assignment['tp_override'],
                ];
            }

            $activityIds = collect($resolved)->pluck('activity.id')->unique()->values();
            $existingIds = DB::table('child_commitment')
                ->where('child_id', $child->id)
                ->whereIn('commitment_id', $activityIds)
                ->pluck('commitment_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $existingLookup = array_fill_keys($existingIds, true);
            $upserts = [];
            $results = [];
            $newlyAssigned = [];

            foreach ($resolved as $item) {
                $activity = $item['activity'];
                $wasAssigned = isset($existingLookup[$activity->id]);
                $upserts[] = [
                    'child_id' => $child->id,
                    'commitment_id' => $activity->id,
                    'tp_override' => $item['tp_override'],
                ];

                if (! $wasAssigned) {
                    $newlyAssigned[] = $activity;
                    $existingLookup[$activity->id] = true;
                }

                $results[] = [
                    'activity' => $activity,
                    'tp_override' => $item['tp_override'],
                    'was_assigned' => $wasAssigned,
                ];
            }

            if ($upserts !== []) {
                DB::table('child_commitment')->upsert(
                    $upserts,
                    ['child_id', 'commitment_id'],
                    ['tp_override'],
                );
            }

            if ($notify && $newlyAssigned !== []) {
                $titles = collect($newlyAssigned)->pluck('title')->unique()->values();
                $summary = $titles->count() === 1
                    ? $titles->first()
                    : $titles->count().' activities';

                app(FamilyNotificationService::class)->notifyFamilyParents(
                    $family,
                    $actor,
                    'activity_assignment_changed',
                    'A child activity was assigned',
                    $actor->name.' assigned '.$summary.' to '.$child->name.'.',
                    [
                        'child_id' => $child->id,
                        'activity_ids' => collect($newlyAssigned)->pluck('id')->values()->all(),
                    ],
                );
            }

            return $results;
        });
    }

    public function familyCategory(Category $category, Family $family): Category
    {
        if ($category->family_id === $family->id) {
            return $category;
        }

        $familyCategory = $family->categories()
            ->where('name', $category->name)
            ->first();

        if ($familyCategory) {
            return $familyCategory;
        }

        $familyCategory = $family->categories()->create([
            'name' => $category->name,
            'description' => $category->description,
            'icon' => $category->icon,
        ]);

        $now = now();
        $rows = $category->commitments()
            ->orderBy('id')
            ->get()
            ->map(fn (Commitment $sourceActivity) => [
                'family_id' => $family->id,
                'category_id' => $familyCategory->id,
                'source_commitment_id' => $sourceActivity->id,
                'title' => $sourceActivity->title,
                'description' => $sourceActivity->description,
                'weight_multiplier' => $sourceActivity->weight_multiplier,
                'default_tp' => $sourceActivity->default_tp,
                'suggested_deduction' => $sourceActivity->suggested_deduction,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->all();

        if ($rows !== []) {
            Commitment::query()->insert($rows);
        }

        return $familyCategory;
    }

    public function familyActivity(Commitment $source, Family $family): ?Commitment
    {
        if ($source->family_id === $family->id) {
            return $source;
        }

        if ($source->family_id !== null || ! $source->category || $source->category->family_id !== null) {
            return null;
        }

        $familyCategory = $this->familyCategory($source->category, $family);

        return $familyCategory->commitments()
            ->where('source_commitment_id', $source->id)
            ->first()
            ?? $familyCategory->commitments()->create([
                'family_id' => $family->id,
                'source_commitment_id' => $source->id,
                'title' => $source->title,
                'description' => $source->description,
                'weight_multiplier' => $source->weight_multiplier,
                'default_tp' => $source->default_tp,
                'suggested_deduction' => $source->suggested_deduction,
            ]);
    }
}
