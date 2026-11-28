<?php

namespace Tests\Unit;

use App\Models\Skill;
use App\Models\SkillAlias;
use App\Services\JobSkillExtractorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobSkillExtractorServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_extracts_required_from_requirements_and_preferred_from_description(): void
    {
        $laravel = Skill::create(['name' => 'Laravel', 'normalized_name' => 'laravel', 'is_active' => true]);
        $mysql   = Skill::create(['name' => 'MySQL', 'normalized_name' => 'mysql', 'is_active' => true]);
        $vue     = Skill::create(['name' => 'Vue.js', 'normalized_name' => 'vue.js', 'is_active' => true]);

        $service = new JobSkillExtractorService();
        $result = $service->extract(
            'Backend Laravel Developer',
            'Tham gia phát triển hệ thống web cùng Vue.js và Laravel.',
            'Thành thạo MySQL và tối ưu truy vấn.'
        );

        $this->assertEqualsCanonicalizing([$laravel->id, $mysql->id], $result['required_skill_ids']);
        $this->assertEqualsCanonicalizing([$vue->id], $result['preferred_skill_ids']);
        $this->assertEmpty(array_intersect($result['required_skill_ids'], $result['preferred_skill_ids']));
    }

    public function test_matches_aliases_and_special_characters(): void
    {
        $js     = Skill::create(['name' => 'JavaScript', 'normalized_name' => 'javascript', 'is_active' => true]);
        SkillAlias::create(['skill_id' => $js->id, 'alias' => 'JS', 'normalized_alias' => 'js', 'is_active' => true]);

        $cpp    = Skill::create(['name' => 'C++', 'normalized_name' => 'c++', 'is_active' => true]);
        $csharp = Skill::create(['name' => 'C#', 'normalized_name' => 'c#', 'is_active' => true]);
        $dotnet = Skill::create(['name' => '.NET', 'normalized_name' => '.net', 'is_active' => true]);
        $node   = Skill::create(['name' => 'Node.js', 'normalized_name' => 'node.js', 'is_active' => true]);

        $service = new JobSkillExtractorService();
        $result = $service->extract(
            'Fullstack Engineer',
            'Ưu tiên biết Node.js và C++.',
            'Yêu cầu kinh nghiệm JS, C# và .NET Core.'
        );

        $this->assertEqualsCanonicalizing(
            [$js->id, $csharp->id, $dotnet->id],
            $result['required_skill_ids']
        );
        $this->assertEqualsCanonicalizing(
            [$node->id, $cpp->id],
            $result['preferred_skill_ids']
        );
    }

    public function test_does_not_false_match_substrings(): void
    {
        $java = Skill::create(['name' => 'Java', 'normalized_name' => 'java', 'is_active' => true]);
        $js   = Skill::create(['name' => 'JavaScript', 'normalized_name' => 'javascript', 'is_active' => true]);

        $service = new JobSkillExtractorService();
        $result = $service->extract(
            'Frontend Engineer',
            'Xây dựng giao diện với JavaScript thuần.',
            'Thành thạo JavaScript ES6.'
        );

        $this->assertContains($js->id, $result['required_skill_ids']);
        $this->assertNotContains($java->id, $result['required_skill_ids']);
        $this->assertNotContains($java->id, $result['preferred_skill_ids']);
    }

    public function test_returns_empty_arrays_when_no_catalog_skills_found(): void
    {
        Skill::create(['name' => 'Laravel', 'normalized_name' => 'laravel', 'is_active' => true]);

        $service = new JobSkillExtractorService();
        $result = $service->extract(
            'Nhân viên kinh doanh',
            'Tìm kiếm và chăm sóc khách hàng doanh nghiệp.',
            'Kỹ năng giao tiếp và đàm phán tốt.'
        );

        $this->assertSame([], $result['required_skill_ids']);
        $this->assertSame([], $result['preferred_skill_ids']);
    }

    public function test_context_aware_extraction_on_real_java_spring_boot_jd(): void
    {
        $java       = Skill::create(['name' => 'Java', 'normalized_name' => 'java', 'is_active' => true]);
        $springBoot = Skill::create(['name' => 'Spring Boot', 'normalized_name' => 'spring boot', 'is_active' => true]);
        $restApi    = Skill::create(['name' => 'RESTful API', 'normalized_name' => 'restful api', 'is_active' => true]);
        $oop        = Skill::create(['name' => 'OOP', 'normalized_name' => 'oop', 'is_active' => true]);
        SkillAlias::create(['skill_id' => $oop->id, 'alias' => 'lập trình hướng đối tượng', 'normalized_alias' => 'lập trình hướng đối tượng', 'is_active' => true]);
        $sql        = Skill::create(['name' => 'SQL', 'normalized_name' => 'sql', 'is_active' => true]);
        $mysql      = Skill::create(['name' => 'MySQL', 'normalized_name' => 'mysql', 'is_active' => true]);
        $postgres   = Skill::create(['name' => 'PostgreSQL', 'normalized_name' => 'postgresql', 'is_active' => true]);
        $html       = Skill::create(['name' => 'HTML', 'normalized_name' => 'html', 'is_active' => true]);
        $css        = Skill::create(['name' => 'CSS', 'normalized_name' => 'css', 'is_active' => true]);
        $js         = Skill::create(['name' => 'JavaScript', 'normalized_name' => 'javascript', 'is_active' => true]);
        $git        = Skill::create(['name' => 'Git', 'normalized_name' => 'git', 'is_active' => true]);
        $github     = Skill::create(['name' => 'GitHub', 'normalized_name' => 'github', 'is_active' => true]);
        $frontend   = Skill::create(['name' => 'Frontend', 'normalized_name' => 'frontend', 'is_active' => true]);

        $title = 'Java Backend Developer (Fresher / Junior)';
        $description = "- Tham gia phát triển hệ thống backend.\n"
            . "- Phối hợp với Frontend Developer để tích hợp giao diện.\n"
            . "- Sử dụng Git quản lý mã nguồn.";
        $requirementsText = "Kiến thức chuyên môn:\n"
            . "- Nắm vững Java và lập trình hướng đối tượng (OOP).\n"
            . "- Có kiến thức về Spring Boot, RESTful API là một lợi thế.\n"
            . "- Thành thạo SQL, có kinh nghiệm với MySQL hoặc PostgreSQL.\n"
            . "- Biết HTML, CSS, JavaScript là điểm cộng.\n"
            . "- Sử dụng thành thạo Git.\n"
            . "Ưu tiên:\n"
            . "- Có tài khoản GitHub với dự án cá nhân.";

        $service = new JobSkillExtractorService();
        $result = $service->extract($title, $description, $requirementsText);

        // Required phải chứa: Java, OOP, SQL, Git
        foreach ([$java->id, $oop->id, $sql->id, $git->id] as $reqId) {
            $this->assertContains($reqId, $result['required_skill_ids']);
        }

        // Required KHÔNG được chứa: HTML, CSS, JavaScript, Spring Boot, RESTful API, GitHub, Frontend
        foreach ([$html->id, $css->id, $js->id, $springBoot->id, $restApi->id, $github->id, $frontend->id] as $excludedId) {
            $this->assertNotContains($excludedId, $result['required_skill_ids']);
        }

        // Preferred phải chứa: Spring Boot, RESTful API, HTML, CSS, JavaScript, MySQL, PostgreSQL, GitHub
        foreach ([$springBoot->id, $restApi->id, $html->id, $css->id, $js->id, $mysql->id, $postgres->id, $github->id] as $prefId) {
            $this->assertContains($prefId, $result['preferred_skill_ids']);
        }

        // Disjoint: giao giữa required và preferred phải rỗng
        $this->assertEmpty(array_intersect($result['required_skill_ids'], $result['preferred_skill_ids']));
    }
}
