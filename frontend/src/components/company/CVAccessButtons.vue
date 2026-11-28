<template>
  <div class="cv-access-wrap">
    <div class="cv-access-buttons">
      <button
        type="button"
        @click="handleView"
        :disabled="viewing || downloading"
        class="btn-view"
      >
        {{ viewing ? 'Đang mở...' : 'Xem CV' }}
      </button>

      <button
        type="button"
        @click="handleDownload"
        :disabled="viewing || downloading"
        class="btn-download"
      >
        {{ downloading ? 'Đang tải...' : 'Tải CV' }}
      </button>
    </div>
    <p v-if="error" class="error-text">{{ error }}</p>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { applicationApi } from '@/services/applicationApi';

const props = defineProps({
  applicationId: {
    type: [Number, String],
    required: true,
  },
  cvFilename: {
    type: String,
    default: 'cv.pdf',
  },
});

const emit = defineEmits(['viewed', 'downloaded']);

const viewing = ref(false);
const downloading = ref(false);
const error = ref('');

const handleView = async () => {
  viewing.value = true;
  error.value = '';
  try {
    const blob = await applicationApi.viewCompanyApplicationCv(props.applicationId);
    const url = window.URL.createObjectURL(blob);
    window.open(url, '_blank');
    setTimeout(() => window.URL.revokeObjectURL(url), 60000);
    emit('viewed');
  } catch (err) {
    error.value = err.message || 'Không thể mở xem CV.';
  } finally {
    viewing.value = false;
  }
};

const handleDownload = async () => {
  downloading.value = true;
  error.value = '';
  try {
    const blob = await applicationApi.downloadCompanyApplicationCv(props.applicationId);
    const url = window.URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = props.cvFilename || 'cv.pdf';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    window.URL.revokeObjectURL(url);
    emit('downloaded');
  } catch (err) {
    error.value = err.message || 'Không thể tải file CV.';
  } finally {
    downloading.value = false;
  }
};
</script>

<style scoped>
.cv-access-wrap {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
}

.cv-access-buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.btn-view {
  background-color: #2563eb;
  color: #ffffff;
  padding: 0.5rem 0.95rem;
  border-radius: 0.375rem;
  border: none;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s;
}

.btn-view:hover:not(:disabled) {
  background-color: #1d4ed8;
}

.btn-download {
  background-color: #ffffff;
  color: #1e293b;
  padding: 0.5rem 0.95rem;
  border-radius: 0.375rem;
  border: 1px solid #cbd5e1;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s, border-color 0.15s;
}

.btn-download:hover:not(:disabled) {
  background-color: #f8fafc;
  border-color: #94a3b8;
}

.btn-view:disabled,
.btn-download:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.error-text {
  color: #dc2626;
  font-size: 0.75rem;
  margin-top: 0.35rem;
}
</style>
