<?php

namespace App\Enums\JobCategories;

enum OccupationLinkKind: string
{
    case Category = 'category';
    case EssentialSkill = 'essential_skill';
    case OptionalSkill = 'optional_skill';
    case Certification = 'certification';
    case Industry = 'industry';
    case Classification = 'classification';
    case Broader = 'broader';
    case Related = 'related';

    /** @return list<self> */
    public static function editable(): array
    {
        return [self::Category, self::EssentialSkill, self::OptionalSkill, self::Certification, self::Industry, self::Related];
    }

    /** @return list<string> */
    public function targetKinds(): array
    {
        return match ($this) {
            self::Category => ['categories', 'subcategories'],
            self::EssentialSkill, self::OptionalSkill => ['skills'],
            self::Certification => ['certifications'],
            self::Industry => ['industries'],
            self::Related => ['professions'],
            default => [],
        };
    }

    public function otherSkillLink(): ?self
    {
        return match ($this) {
            self::EssentialSkill => self::OptionalSkill,
            self::OptionalSkill => self::EssentialSkill,
            default => null,
        };
    }
}
