<?php

namespace App\Services;

use App\Models\Skill;
use App\Models\SkillAlias;

class JobSkillExtractorService
{
    /**
     * Tự động trích xuất kỹ năng bắt buộc và kỹ năng ưu tiên theo ngữ cảnh từ JD.
     *
     * @return array{required_skill_ids: int[], preferred_skill_ids: int[]}
     */
    public function extract(string $title, string $description, string $requirementsText): array
    {
        $termMap = $this->buildSortedTermMap();
        if (empty($termMap)) {
            return [
                'required_skill_ids'  => [],
                'preferred_skill_ids' => [],
            ];
        }

        $requiredIds  = [];
        $preferredIds = [];

        // 1. Quét tiêu đề -> required
        $cleanTitle = $this->stripNegativeContext($title);
        foreach ($this->matchSkillIds($cleanTitle, $termMap) as $id) {
            $requiredIds[] = $id;
        }

        // 2. Phân loại theo dòng trong requirements_text
        $sectionMode = 'required';
        $lines = preg_split('/\R/u', $requirementsText) ?: [];

        foreach ($lines as $rawLine) {
            $line = trim((string) $rawLine);
            if ($line === '') {
                continue;
            }

            // Gỡ ký tự bullet/đánh số đầu dòng để nhận diện tiêu đề tiểu mục chính xác
            $headingCandidate = preg_replace('/^(?:[•\-*+]+|\d+[.)])\s*/u', '', $line);

            if (preg_match('/^(ưu tiên|điểm cộng|lợi thế|nice to have|preferred|bonus)\s*:?/iu', $headingCandidate)) {
                $sectionMode = 'preferred';
                $afterColon = preg_replace('/^(?:ưu tiên|điểm cộng|lợi thế|nice to have|preferred|bonus)\s*:?\s*/iu', '', $headingCandidate);
                if (trim((string) $afterColon) === '') {
                    continue;
                }
                $line = $afterColon;
            } elseif (preg_match('/^(kiến thức chuyên môn|yêu cầu bắt buộc|kỹ năng|requirements|must have)\s*:?/iu', $headingCandidate)) {
                $sectionMode = 'required';
                $afterColon = preg_replace('/^(?:kiến thức chuyên môn|yêu cầu bắt buộc|kỹ năng|requirements|must have)\s*:?\s*/iu', '', $headingCandidate);
                if (trim((string) $afterColon) === '') {
                    continue;
                }
                $line = $afterColon;
            }

            $filteredLine = $this->stripNegativeContext($line);
            if (trim($filteredLine) === '') {
                continue;
            }

            $lineSkillIds = $this->matchSkillIds($filteredLine, $termMap);
            if (empty($lineSkillIds)) {
                continue;
            }

            // Inline Preferred Cue: cả dòng mang nghĩa ưu tiên/điểm cộng
            if (preg_match('/(là một lợi thế|là lợi thế|là điểm cộng|không bắt buộc|ưu tiên|nice to have|is a plus|bonus|optional)/iu', $filteredLine)) {
                foreach ($lineSkillIds as $id) {
                    $preferredIds[] = $id;
                }
                continue;
            }

            if ($sectionMode === 'preferred') {
                foreach ($lineSkillIds as $id) {
                    $preferredIds[] = $id;
                }
                continue;
            }

            // Kiểm tra cụm thay thế OR (A hoặc B / A or B / A / B)
            $orSkillIds = $this->extractOrAlternativeSkillIds($filteredLine, $termMap);
            if (!empty($orSkillIds)) {
                foreach ($orSkillIds as $id) {
                    $preferredIds[] = $id;
                }
                foreach ($lineSkillIds as $id) {
                    if (!in_array($id, $orSkillIds, true)) {
                        $requiredIds[] = $id;
                    }
                }
                continue;
            }

            foreach ($lineSkillIds as $id) {
                $requiredIds[] = $id;
            }
        }

        // 3. Quét description (sau khi lọc Negative Context) -> preferred nếu chưa có trong required
        $cleanDesc = $this->stripNegativeContext($description);
        foreach ($this->matchSkillIds($cleanDesc, $termMap) as $id) {
            $preferredIds[] = $id;
        }

        // 4. Đảm bảo 2 tập rời nhau (disjoint)
        $requiredIds  = array_values(array_unique(array_map('intval', $requiredIds)));
        $preferredIds = array_values(array_diff(array_unique(array_map('intval', $preferredIds)), $requiredIds));

        return [
            'required_skill_ids'  => $requiredIds,
            'preferred_skill_ids' => $preferredIds,
        ];
    }

    /**
     * Loại bỏ tạm các mệnh đề nhắc tới đội ngũ/vị trí khác để tránh bắt nhầm kỹ năng.
     */
    private function stripNegativeContext(string $text): string
    {
        return (string) preg_replace(
            '/(phối hợp với|làm việc cùng|hỗ trợ đội ngũ|collaborate with|work closely with)[^.,;\n]*/iu',
            ' ',
            $text
        );
    }

    /**
     * Tìm các kỹ năng nằm trong cụm thay thế OR (vd "MySQL hoặc PostgreSQL")
     * để đưa sang preferred, giữ nguyên kỹ năng nền tảng (vd "SQL") ở required.
     *
     * @param array<string, int> $termMap
     * @return int[]
     */
    private function extractOrAlternativeSkillIds(string $line, array $termMap): array
    {
        if (!preg_match('/\s+(?:hoặc|or)\s+|\s*\/\s*/iu', $line)) {
            return [];
        }

        $orIds = [];
        // Tách theo dấu câu/ngoặc để cô lập cụm chứa từ nối OR
        $clauses = preg_split('/[,;()]+/u', $line) ?: [$line];
        foreach ($clauses as $clause) {
            if (!preg_match('/\s+(?:hoặc|or)\s+|\s*\/\s*/iu', $clause)) {
                continue;
            }
            $parts = preg_split('/\s+(?:hoặc|or)\s+|\s*\/\s*/iu', $clause) ?: [];
            if (count($parts) < 2) {
                continue;
            }

            $partMatched = [];
            foreach ($parts as $part) {
                $ids = $this->matchSkillIds($part, $termMap);
                if (!empty($ids)) {
                    $partMatched[] = $ids;
                }
            }

            // Chỉ coi là cụm thay thế OR khi có ít nhất 2 vế chứa kỹ năng
            if (count($partMatched) >= 2) {
                foreach ($partMatched as $ids) {
                    foreach ($ids as $id) {
                        $orIds[$id] = true;
                    }
                }
            }
        }

        return array_keys($orIds);
    }

    /**
     * Nạp từ điển [term => skill_id] từ skills và skill_aliases đang active,
     * sắp xếp độ dài term giảm dần để ưu tiên khớp chuỗi dài trước.
     *
     * @return array<string, int>
     */
    private function buildSortedTermMap(): array
    {
        $map = [];

        $skills = Skill::where('is_active', true)->get(['id', 'name', 'normalized_name']);
        foreach ($skills as $skill) {
            foreach ([$skill->name, $skill->normalized_name] as $rawTerm) {
                $term = mb_strtolower(trim((string) $rawTerm), 'UTF-8');
                if ($term !== '' && !isset($map[$term])) {
                    $map[$term] = (int) $skill->id;
                }
            }
        }

        $aliases = SkillAlias::query()
            ->join('skills', 'skills.id', '=', 'skill_aliases.skill_id')
            ->where('skill_aliases.is_active', true)
            ->where('skills.is_active', true)
            ->get(['skill_aliases.skill_id', 'skill_aliases.alias', 'skill_aliases.normalized_alias']);

        foreach ($aliases as $alias) {
            foreach ([$alias->alias, $alias->normalized_alias] as $rawTerm) {
                $term = mb_strtolower(trim((string) $rawTerm), 'UTF-8');
                if ($term !== '' && !isset($map[$term])) {
                    $map[$term] = (int) $alias->skill_id;
                }
            }
        }

        uksort($map, fn (string $a, string $b) => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));

        return $map;
    }

    /**
     * Khớp các term trong văn bản với biên từ hỗ trợ ký tự đặc biệt công nghệ
     * (C++, C#, .NET, Vue.js, Node.js, RESTful API) và tránh khớp nhầm chuỗi con.
     *
     * @param array<string, int> $termMap
     * @return int[]
     */
    private function matchSkillIds(string $text, array $termMap): array
    {
        if (trim($text) === '') {
            return [];
        }

        $matchedIds = [];
        $workingText = $text;

        foreach ($termMap as $term => $skillId) {
            $pattern = '/(?<![\p{L}\p{N}_+#.])' . preg_quote($term, '/') . '(?![\p{L}\p{N}_+#]|\.\p{L})/iu';
            if (preg_match($pattern, $workingText)) {
                $matchedIds[$skillId] = true;
                $workingText = (string) preg_replace($pattern, ' ', $workingText);
            }
        }

        return array_keys($matchedIds);
    }
}
