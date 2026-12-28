<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use ThirdParty\BlogArticle\Model\Catalog\ComparisonProfiles;

final class GuideShoppingTest extends TestCase
{
    public function testSharedCategoryPriorityDefaultAndUnits(): void
    {
        $profiles = ComparisonProfiles::parse('[
            {"category":0,"attributes":{"material":""}},
            {"category":12,"attributes":{"width":"cm","height":"cm","material":""}},
            {"category":8,"attributes":{"height":"in"}}
        ]');
        $selected = ComparisonProfiles::choose($profiles, [[8, 12, 7], [12, 8]]);
        self::assertSame(['width' => 'cm', 'height' => 'cm', 'material' => ''], $selected['attributes']);
        self::assertSame($profiles[8], ComparisonProfiles::choose($profiles, [[8], [8, 12]]));
        self::assertSame($profiles[0], ComparisonProfiles::choose($profiles, [[8], [12]]));
        self::assertNull(ComparisonProfiles::choose([], []));
    }

    public function testOnlyKnownValuesMatchAndZeroIsPreserved(): void
    {
        $profiles = ComparisonProfiles::parse('[{"category":0,"attributes":{"width":"cm"},"rules":[
            {"attribute":"width","operator":"lte","value":60,"label":"For a narrow room"}
        ]}]');
        $rule = $profiles[0]['rules'][0];
        self::assertTrue(ComparisonProfiles::match($rule, '60.0'));
        self::assertTrue(ComparisonProfiles::match($rule, '0'));
        self::assertFalse(ComparisonProfiles::match($rule, ''));
        self::assertFalse(ComparisonProfiles::match($rule, '60 cm'));
        self::assertFalse(ComparisonProfiles::match($rule, '60.1'));
        self::assertTrue(ComparisonProfiles::match(['operator' => 'gte', 'value' => 4], '4.2'));
        self::assertFalse(ComparisonProfiles::match(['operator' => 'eq', 'value' => '01'], '1'));
    }

    public function testMalformedProfilesCannotSelectAttributesOrExecuteRules(): void
    {
        $entry = ['category' => 8, 'attributes' => ['width' => 'cm']];
        foreach ([
            '{', 'null', '[1]', '["text"]', json_encode([$entry, $entry]),
            '[{"category":-1,"attributes":{"width":"cm"}}]',
            '[{"category":0,"attributes":{"*":""}}]',
            '[{"category":0,"attributes":{"width":"<html>"}}]',
            '[{"category":0,"attributes":{"a":"","b":"","c":"","d":"","e":"","f":""}}]',
            json_encode([$entry + ['rules' => [['attribute' => 'cost', 'operator' => 'eq', 'value' => 0, 'label' => 'x']]]]),
            json_encode([$entry + ['rules' => [['attribute' => 'width', 'operator' => 'eval', 'value' => 0, 'label' => 'x']]]]),
        ] as $input) {
            try {
                ComparisonProfiles::parse($input);
                self::fail('Accepted malformed profile ' . $input);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
