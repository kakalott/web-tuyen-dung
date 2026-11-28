<template>
  <form @submit.prevent="handleSubmit" class="upload-form">
    <div v-if="errorMsg" class="upload-error">
      {{ errorMsg }}
    </div>

    <div class="field">
      <label class="field-label">Chọn file CV (PDF, tối đa 5MB)</label>
      <input
        ref="fileInput"
        type="file"
        accept=".pdf,application/pdf"
        @change="handleFileChange"
        class="file-input"
      />
      <p class="field-hint">
        Chỉ hỗ trợ file PDF có lớp văn bản (không hỗ trợ PDF ảnh scan).
      </p>
    </div>

    <div class="form-actions">
      <button
        type="submit"
        :disabled="!selectedFile || uploading"
        class="btn-submit"
      >
        {{ uploading ? 'Đang tải lên & phân tích...' : 'Tải lên CV' }}
      </button>
    </div>
  </form>
</template>

<script setup>
import { ref } from 'vue';
import { cvApi } from '@/services/cvApi';

const emit = defineEmits(['uploaded']);

const fileInput = ref(null);
const selectedFile = ref(null);
const uploading = ref(false);
const errorMsg = ref('');

const MAX_SIZE_BYTES = 5 * 1024 * 1024; // 5MB

const handleFileChange = (event) => {
  errorMsg.value = '';
  const file = event.target.files?.[0];
  if (!file) {
    selectedFile.value = null;
    return;
  }

  const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
  if (!isPdf) {
    errorMsg.value = 'Chỉ chấp nhận tệp định dạng PDF (.pdf).';
    selectedFile.value = null;
    if (fileInput.value) fileInput.value.value = '';
    return;
  }

  if (file.size > MAX_SIZE_BYTES) {
    errorMsg.value = 'Dung lượng file không được vượt quá 5MB.';
    selectedFile.value = null;
    if (fileInput.value) fileInput.value.value = '';
    return;
  }

  selectedFile.value = file;
};

const handleSubmit = async () => {
  if (!selectedFile.value) return;
  uploading.value = true;
  errorMsg.value = '';
  try {
    const res = await cvApi.upload(selectedFile.value);
    const uploadedCv = res.data || res;
    selectedFile.value = null;
    if (fileInput.value) fileInput.value.value = '';
    emit('uploaded', uploadedCv);
  } catch (err) {
    errorMsg.value = err.message || 'Tải lên CV thất bại. Vui lòng thử lại.';
  } finally {
    uploading.value = false;
  }
};
</script>

<style scoped>
.upload-form {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.upload-error {
  padding: 0.65rem 0.85rem;
  border-radius: 0.375rem;
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #b91c1c;
  font-size: 0.875rem;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}

.field-label {
  font-size: 0.875rem;
  font-weight: 600;
  color: #1e293b;
}

.file-input {
  width: 100%;
  padding: 0.5rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.375rem;
  background: #f8fafc;
  font-size: 0.875rem;
  color: #334155;
}

.field-hint {
  margin: 0;
  font-size: 0.75rem;
  color: #64748b;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
}

.btn-submit {
  background: #2563eb;
  color: #ffffff;
  border: none;
  padding: 0.55rem 1.1rem;
  border-radius: 0.5rem;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-submit:hover {
  background: #1d4ed8;
}

.btn-submit:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
</style>
