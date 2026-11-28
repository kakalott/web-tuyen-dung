import unicodedata
import re


def normalize(text: str) -> str:
    if not text:
        return ""
    # Chuẩn hóa Unicode NFC để giữ nguyên dấu tiếng Việt
    text = unicodedata.normalize("NFC", text)
    # Loại bỏ ký tự bullet trang trí đầu dòng (•, -, *, 1., 2.)
    text = re.sub(r'(?m)^\s*(?:[•\-\*]+|\d+[.)])\s+', '', text)
    # Chuyển chữ thường
    text = text.lower()
    # Gộp khoảng trắng, newline thừa
    text = re.sub(r'\s+', ' ', text)
    return text.strip()
