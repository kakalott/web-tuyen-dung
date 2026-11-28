<template>
  <div class="unified-skill-wrap">
    <label class="field-label">
      Kỹ năng của bạn
      <span class="field-hint">(Nhập tên kỹ năng và nhấn Enter để thêm)</span>
    </label>

    <!-- Khung chứa các thẻ Tag + Ô input duy nhất -->
    <div class="tag-box" @click="focusInput">
      <!-- Danh sách thẻ kỹ năng đã chọn -->
      <span
        v-for="(skill, index) in modelValue"
        :key="skill.toLowerCase()"
        class="tag-chip"
      >
        {{ skill }}
        <button
          type="button"
          @click.stop="removeSkill(index)"
          class="tag-remove"
          aria-label="Xóa kỹ năng"
        >
          &times;
        </button>
      </span>

      <!-- Ô gõ tự do -->
      <input
        ref="inputRef"
        v-model="query"
        type="text"
        :placeholder="modelValue.length === 0 ? 'Ví dụ: JavaScript, Laravel, LangChain...' : 'Thêm kỹ năng...'"
        class="tag-input"
        @keydown.enter.prevent="handleEnter"
        @keydown.,.prevent="handleEnter"
        @keydown.backspace="handleBackspace"
        @input="handleSearch"
        @blur="closeDropdownDelayed"
      />

      <!-- Dropdown gợi ý nhẹ (tùy chọn bấm, không bắt buộc) -->
      <ul v-if="showDropdown && suggestions.length > 0" class="suggestions-list">
        <li
          v-for="item in suggestions"
          :key="item.id"
          @mousedown.prevent="addSkill(item.name)"
          class="suggestion-item"
        >
          <span>{{ item.name }}</span>
          <span class="suggestion-hint">Gợi ý</span>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { apiClient } from '@/services/apiClient';

const props = defineProps({
  modelValue: {
    type: Array,
    default: () => [],
  },
});

const emit = defineEmits(['update:modelValue']);

const inputRef = ref(null);
const query = ref('');
const suggestions = ref([]);
const showDropdown = ref(false);
let searchTimer = null;

const focusInput = () => inputRef.value?.focus();

const addSkill = (rawName) => {
  const cleaned = rawName.replace(/\s+/g, ' ').trim();
  if (!cleaned) return;

  const exists = props.modelValue.some(
    (s) => s.toLowerCase() === cleaned.toLowerCase()
  );

  if (!exists) {
    emit('update:modelValue', [...props.modelValue, cleaned]);
  }

  query.value = '';
  suggestions.value = [];
  showDropdown.value = false;
};

const removeSkill = (index) => {
  const updated = [...props.modelValue];
  updated.splice(index, 1);
  emit('update:modelValue', updated);
};

const handleEnter = () => {
  if (query.value.trim()) {
    addSkill(query.value);
  }
};

const handleBackspace = () => {
  if (query.value === '' && props.modelValue.length > 0) {
    removeSkill(props.modelValue.length - 1);
  }
};

const handleSearch = () => {
  clearTimeout(searchTimer);
  const keyword = query.value.trim();
  if (keyword.length < 1) {
    suggestions.value = [];
    showDropdown.value = false;
    return;
  }

  searchTimer = setTimeout(async () => {
    try {
      const res = await apiClient.request(
        'GET',
        `/catalog/skills?search=${encodeURIComponent(keyword)}`
      );
      const list = res.data?.items || res.data || [];
      suggestions.value = list.filter(
        (item) =>
          !props.modelValue.some(
            (selected) => selected.toLowerCase() === item.name.toLowerCase()
          )
      );
      showDropdown.value = true;
    } catch {
      suggestions.value = [];
    }
  }, 200);
};

const closeDropdownDelayed = () => {
  setTimeout(() => {
    showDropdown.value = false;
  }, 150);
};
</script>

<style scoped>
.unified-skill-wrap {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}

.field-label {
  font-weight: 600;
  color: #1e293b;
  font-size: 0.875rem;
}

.field-hint {
  font-weight: 400;
  font-size: 0.75rem;
  color: #64748b;
  margin-left: 0.25rem;
}

.tag-box {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.45rem;
  padding: 0.55rem 0.65rem;
  background: #ffffff;
  border: 1px solid #cbd5e1;
  border-radius: 0.5rem;
  cursor: text;
}

.tag-box:focus-within {
  border-color: #2563eb;
  box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12);
}

.tag-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.25rem 0.65rem;
  border-radius: 9999px;
  font-size: 0.8125rem;
  font-weight: 500;
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
}

.tag-remove {
  background: none;
  border: none;
  color: #3b82f6;
  cursor: pointer;
  font-size: 1rem;
  line-height: 1;
  padding: 0;
}

.tag-remove:hover {
  color: #1e40af;
}

.tag-input {
  flex: 1;
  min-width: 180px;
  border: none;
  outline: none;
  font-size: 0.875rem;
  padding: 0.25rem 0;
  background: transparent;
  color: #0f172a;
}

.suggestions-list {
  position: absolute;
  left: 0;
  right: 0;
  top: 100%;
  margin: 0.25rem 0 0;
  padding: 0;
  list-style: none;
  z-index: 20;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
  max-height: 12rem;
  overflow-y: auto;
}

.suggestion-item {
  padding: 0.5rem 0.75rem;
  font-size: 0.875rem;
  color: #334155;
  cursor: pointer;
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.suggestion-item:hover {
  background: #eff6ff;
}

.suggestion-hint {
  font-size: 0.75rem;
  color: #94a3b8;
}
</style>
