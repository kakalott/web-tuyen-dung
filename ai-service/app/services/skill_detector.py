import re
from typing import List
from app.schemas.extraction import SkillCatalogItem, DetectedSkill


def detect_skills(normalized_text: str, catalog: List[SkillCatalogItem]) -> List[DetectedSkill]:
    detected = []
    seen_skill_ids = set()

    # Tạo danh sách các từ khóa cần tìm (bao gồm canonical_name và aliases)
    search_terms = []
    for item in catalog:
        terms = [item.canonical_name] + item.aliases
        for term in terms:
            norm_term = term.lower().strip()
            if norm_term:
                search_terms.append((norm_term, item.skill_id, term))

    # Sắp xếp độ dài giảm dần để ưu tiên match cụm dài (e.g. "JavaScript" trước "Java")
    search_terms.sort(key=lambda x: len(x[0]), reverse=True)

    working_text = normalized_text

    for norm_term, skill_id, original_alias in search_terms:
        if skill_id in seen_skill_ids:
            continue

        # Regex boundary an toàn cho ký tự đặc biệt công nghệ (C++, C#, .NET, Node.js, RESTful API)
        # Lookahead (?![\w+#]|\.\w) cho phép dấu chấm kết thúc câu nhưng vẫn chặn khớp nhầm tiền tố của "Node.js"
        escaped_term = re.escape(norm_term)
        pattern = r'(?<![\w+#.])' + escaped_term + r'(?![\w+#]|\.\w)'

        if re.search(pattern, working_text):
            detected.append(DetectedSkill(skill_id=skill_id, matched_alias=original_alias))
            seen_skill_ids.add(skill_id)
            # Thay thế vùng đã khớp bằng khoảng trắng để tránh term ngắn hơn khớp nhầm chuỗi con
            working_text = re.sub(pattern, ' ', working_text)

    return detected
