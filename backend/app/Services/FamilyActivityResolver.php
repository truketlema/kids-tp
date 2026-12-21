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
            $results = [];
            $newlyAssigned = [];

            foreach ($assignments as $assignment) {
                $source = Commitment::query()
                    ->with('category')
                    ->lockForUpdate()
                    ->find($assignment['id']);

                if (! $source) {
                    throw new InvalidArgumentException('This activity was not found in your family.');
                }

                $activity = $this->familyActivity($source, $family);

                if (! $activity) {
                    throw new InvalidArgumentException('This activity was not found in your family.');
                }

                $wasAssigned = $child->commitments()->whereKey($activity->id)->exists();
                $child->commitments()->syncWithoutDetaching([
                    $activity->id => ['tp_override' => $assignment['tp_override']],
                ]);

                if (! $wasAssigned) {
                    $newlyAssigned[] = $activity;
                }

                $results[] = [
                    'activity' => $activity,
                    'tp_override' => (int) $assignment['tp_override'],
                    'was_assigned' => $wasAssigned,
                ];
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

        $category->commitments()
            ->orderBy('id')
            ->get()
            ->each(function (Commitment $sourceActivity) use ($familyCategory, $family) {
                $familyCategory->commitments()->create([
                    'family_id' => $family->id,
                    'source_commitment_id' => $sourceActivity->id,
                    'title' => $sourceActivity->title,
                    'description' => $sourceActivity->description,
                    'weight_multiplier' => $sourceActivity->weight_multiplier,
                    'default_tp' => $sourceActivity->default_tp,
                    'suggested_deduction' => $sourceActivity->suggested_deduction,
                ]);
            });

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
