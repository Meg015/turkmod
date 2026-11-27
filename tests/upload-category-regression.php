<?php

declare(strict_types=1);

use App\Modules\TopicWorkflow\Services\TopicFormRules;

require_once dirname(__DIR__) . '/includes/autoloader.php';

$spintires = ['id' => 9, 'parent_id' => null, 'depth' => 0];
$truckSimulator = ['id' => 5, 'parent_id' => null, 'depth' => 0];
$truckGroup = ['id' => 15, 'parent_id' => 5, 'depth' => 1];
$trucks = ['id' => 27, 'parent_id' => 15, 'depth' => 2];
$maps = ['id' => 18, 'parent_id' => 5, 'depth' => 1];

if (TopicFormRules::uploadableCategoryIds([$spintires, $truckSimulator, $truckGroup, $trucks, $maps]) !== [9 => true, 27 => true, 18 => true]) {
    throw new RuntimeException('Standalone roots and nested leaves are selectable. Parent groups are excluded.');
}
if (TopicFormRules::uploadableCategoryIds([$spintires]) !== [9 => true]) {
    throw new RuntimeException('The upload form remains available when every category is a standalone root.');
}
if (TopicFormRules::uploadableCategoryIds([]) !== []) {
    throw new RuntimeException('An empty category tree has no upload destinations.');
}

$uploadable = [9 => true, 27 => true, 18 => true];
foreach ([
    ['9', null, 9],
    ['27', 5, 27],
    ['5', null, null],
    ['5', 5, 5],
    ['15', 5, null],
    ['5', 15, null],
    ['42', 5, null],
    ['', 5, null],
    [['9'], 5, null],
] as [$submitted, $current, $expected]) {
    if (TopicFormRules::categoryId($submitted, $uploadable, $current) !== $expected) {
        throw new RuntimeException('The category must be selectable or match the current category of the mod being edited.');
    }
}

echo "Upload category regression checks passed.\n";
