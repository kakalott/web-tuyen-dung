<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\JobGroup;
use App\Models\EmploymentType;
use App\Models\WorkMode;
use App\Models\SeniorityLevel;
use App\Models\Skill;
use App\Models\SkillAlias;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Job Groups
        $groups = ['Backend Development', 'Frontend Development'];
        foreach ($groups as $group) {
            JobGroup::updateOrCreate(['name' => $group]);
        }

        // 2. Employment Types
        $types = ['Internship', 'Full-time'];
        foreach ($types as $type) {
            EmploymentType::updateOrCreate(['name' => $type]);
        }

        // 3. Work Modes
        $modes = ['On-site', 'Remote', 'Hybrid'];
        foreach ($modes as $mode) {
            WorkMode::updateOrCreate(['name' => $mode]);
        }

        // 4. Seniority Levels
        $levels = ['Intern', 'Fresher', 'Junior'];
        foreach ($levels as $level) {
            SeniorityLevel::updateOrCreate(['name' => $level]);
        }

        // 5. Skills
        $skills = [
            ['name' => 'PHP', 'normalized_name' => 'php'],
            ['name' => 'Laravel', 'normalized_name' => 'laravel'],
            ['name' => 'Java', 'normalized_name' => 'java'],
            ['name' => 'Spring Boot', 'normalized_name' => 'spring boot'],
            ['name' => 'REST API', 'normalized_name' => 'rest api'],
            ['name' => 'OOP', 'normalized_name' => 'oop'],
            ['name' => 'SQL', 'normalized_name' => 'sql'],
            ['name' => 'MySQL', 'normalized_name' => 'mysql'],
            ['name' => 'PostgreSQL', 'normalized_name' => 'postgresql'],
            ['name' => 'HTML', 'normalized_name' => 'html'],
            ['name' => 'CSS', 'normalized_name' => 'css'],
            ['name' => 'JavaScript', 'normalized_name' => 'javascript'],
            ['name' => 'Vue.js', 'normalized_name' => 'vue.js'],
            ['name' => 'Git', 'normalized_name' => 'git'],
            ['name' => 'GitHub', 'normalized_name' => 'github'],
        ];

        foreach ($skills as $skillData) {
            Skill::updateOrCreate(
                ['normalized_name' => $skillData['normalized_name']],
                ['name' => $skillData['name'], 'is_active' => true]
            );
        }

        // 6. Skill Aliases (song ngữ Anh-Việt)
        $aliases = [
            'spring boot' => [
                ['alias' => 'Spring', 'normalized_alias' => 'spring'],
                ['alias' => 'SpringBoot', 'normalized_alias' => 'springboot'],
            ],
            'rest api' => [
                ['alias' => 'RESTful API', 'normalized_alias' => 'restful api'],
                ['alias' => 'RESTful', 'normalized_alias' => 'restful'],
            ],
            'oop' => [
                ['alias' => 'Lập trình hướng đối tượng', 'normalized_alias' => 'lập trình hướng đối tượng'],
                ['alias' => 'Hướng đối tượng', 'normalized_alias' => 'hướng đối tượng'],
            ],
            'postgresql' => [
                ['alias' => 'Postgres', 'normalized_alias' => 'postgres'],
            ],
            'html' => [
                ['alias' => 'HTML5', 'normalized_alias' => 'html5'],
            ],
            'css' => [
                ['alias' => 'CSS3', 'normalized_alias' => 'css3'],
            ],
            'javascript' => [
                ['alias' => 'JS', 'normalized_alias' => 'js'],
                ['alias' => 'ES6', 'normalized_alias' => 'es6'],
            ],
        ];

        foreach ($aliases as $normSkillName => $aliasList) {
            $skill = Skill::where('normalized_name', $normSkillName)->first();
            if ($skill) {
                foreach ($aliasList as $aliasData) {
                    SkillAlias::updateOrCreate(
                        ['normalized_alias' => $aliasData['normalized_alias']],
                        ['skill_id' => $skill->id, 'alias' => $aliasData['alias'], 'is_active' => true]
                    );
                }
            }
        }
    }
}
