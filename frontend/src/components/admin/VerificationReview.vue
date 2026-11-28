<template>
  <div class="verification-review">
    <h3 class="review-title">Trạng thái &amp; Xét duyệt</h3>

    <!-- Trạng thái ĐÃ XÁC MINH -->
    <div v-if="company.verification_status === 'verified'" class="state-box verified-box">
      <div class="state-badge verified">✅ Đã xác minh (Hợp lệ)</div>
      <div class="state-meta">
        <p v-if="company.verifier?.name">
          <strong>Người duyệt:</strong> {{ company.verifier.name }}
        </p>
        <p v-if="company.verified_at">
          <strong>Thời điểm:</strong> {{ formatDate(company.verified_at) }}
        </p>
        <p v-if="company.verification_note">
          <strong>Ghi chú:</strong> {{ company.verification_note }}
        </p>
      </div>

      <button
        type="button"
        @click="openModal('revoke')"
        :disabled="submitting"
        class="btn-action revoke-btn"
      >
        🚫 Thu hồi xác minh
      </button>
    </div>

    <!-- Trạng thái CHƯA XÁC MINH -->
    <div v-else class="state-box unverified-box">
      <div v-if="company.verified_by !== null && company.verified_by !== undefined" class="state-badge revoked">
        ⚠️ Đã thu hồi / Cần bổ sung
      </div>
      <div v-else class="state-badge pending">
        ⏳ Chờ duyệt mới
      </div>

      <p v-if="company.verification_note" class="last-note">
        <strong>Lý do gần nhất:</strong> {{ company.verification_note }}
      </p>

      <div class="action-buttons">
        <button
          type="button"
          @click="openModal('approve')"
          :disabled="submitting"
          class="btn-action approve-btn"
        >
          ✓ Phê duyệt xác minh
        </button>

        <button
          type="button"
          @click="openModal('request_info')"
          :disabled="submitting"
          class="btn-action warn-btn"
        >
          ✏️ Yêu cầu bổ sung
        </button>

        <button
          type="button"
          @click="openModal('reject')"
          :disabled="submitting"
          class="btn-action revoke-btn"
        >
          ✕ Từ chối hồ sơ
        </button>
      </div>
    </div>

    <!-- Popup xác nhận thao tác -->
    <div v-if="modalOpen" class="modal-overlay" @click.self="closeModal">
      <div class="modal-card" role="dialog" aria-modal="true">
        <h3 class="modal-title">{{ modalTitle }}</h3>
        <p class="modal-subtitle">
          Doanh nghiệp: <strong>{{ company.company_name }}</strong>
        </p>

        <div v-if="modalMode === 'revoke'" class="revoke-warning">
          ⚠️ Khi thu hồi xác minh, doanh nghiệp sẽ bị khóa quyền đăng tin mới và xem CV mới; các ứng viên có đơn đang chờ sẽ nhận được thông báo tạm hoãn xử lý.
        </div>

        <div class="modal-field">
          <label class="field-label">
            {{ modalMode === 'approve' ? 'Ghi chú xác minh (Tùy chọn):' : 'Lý do (Bắt buộc):' }}
          </label>
          <textarea
            v-model="modalNote"
            rows="4"
            class="modal-textarea"
            :placeholder="modalPlaceholder"
          ></textarea>
        </div>

        <label v-if="modalMode === 'revoke'" class="checkbox-row">
          <input type="checkbox" v-model="hideActiveJobs" />
          <span>
            Tạm ẩn toàn bộ tin tuyển dụng đang hoạt động của doanh nghiệp này
            (<strong>{{ company.active_jobs_count ?? 0 }}</strong> tin)
          </span>
        </label>

        <div
          v-if="modalMode === 'approve' && (company.revoked_hidden_jobs_count ?? 0) > 0"
          class="restore-box"
        >
          <label class="checkbox-row">
            <input type="checkbox" v-model="restoreHiddenJobs" />
            <span>
              Tự động hiển thị lại <strong>{{ company.revoked_hidden_jobs_count }}</strong> tin tuyển dụng đã duyệt còn hiệu lực bị tạm ẩn khi thu hồi xác minh
            </span>
          </label>
          <p class="restore-hint">
            Các tin bị ẩn riêng lẻ do vi phạm nội dung hoặc đã quá hạn nộp hồ sơ sẽ không bị mở lại.
          </p>
        </div>

        <div v-if="modalError" class="modal-error">{{ modalError }}</div>

        <div class="modal-actions">
          <button type="button" @click="closeModal" :disabled="submitting" class="btn-cancel">
            Hủy
          </button>
          <button
            type="button"
            @click="submitModal"
            :disabled="submitting || (modalMode !== 'approve' && !modalNote.trim())"
            :class="['btn-confirm', (modalMode === 'revoke' || modalMode === 'reject') ? 'danger' : modalMode === 'request_info' ? 'warning' : 'primary']"
          >
            {{ submitting ? 'Đang xử lý...' : modalConfirmLabel }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
  company: { type: Object, required: true },
  submitting: { type: Boolean, default: false },
});

const emit = defineEmits(['verify']);

const modalOpen = ref(false);
const modalMode = ref('approve'); // 'approve' | 'revoke' | 'request_info' | 'reject'
const modalNote = ref('');
const hideActiveJobs = ref(true);
const restoreHiddenJobs = ref(true);
const modalError = ref('');

const modalTitle = computed(() => {
  if (modalMode.value === 'revoke') return 'Thu hồi xác minh doanh nghiệp';
  if (modalMode.value === 'reject') return 'Từ chối hồ sơ xác minh';
  if (modalMode.value === 'request_info') return 'Yêu cầu bổ sung hồ sơ';
  return 'Phê duyệt xác minh doanh nghiệp';
});

const modalPlaceholder = computed(() => {
  if (modalMode.value === 'revoke') return 'Nhập lý do thu hồi xác minh...';
  if (modalMode.value === 'reject') return 'Nhập lý do từ chối hồ sơ...';
  if (modalMode.value === 'request_info') return 'Nhập lý do hoặc thông tin cần bổ sung...';
  return 'Ghi chú đối chiếu hồ sơ (không bắt buộc)...';
});

const modalConfirmLabel = computed(() => {
  if (modalMode.value === 'revoke') return 'Xác nhận thu hồi';
  if (modalMode.value === 'reject') return 'Xác nhận từ chối';
  if (modalMode.value === 'request_info') return 'Gửi yêu cầu bổ sung';
  return 'Xác nhận phê duyệt';
});

const openModal = (mode) => {
  modalMode.value = mode;
  modalNote.value = mode === 'approve' ? 'Hồ sơ doanh nghiệp hợp lệ.' : '';
  hideActiveJobs.value = true;
  restoreHiddenJobs.value = true;
  modalError.value = '';
  modalOpen.value = true;
};

const closeModal = () => {
  if (props.submitting) return;
  modalOpen.value = false;
};

const submitModal = () => {
  if (modalMode.value !== 'approve' && !modalNote.value.trim()) {
    modalError.value = 'Vui lòng nhập lý do chi tiết.';
    return;
  }

  const actionMap = {
    approve: 'approve',
    request_info: 'request_supplement',
    reject: 'reject',
    revoke: 'reject',
  };

  modalOpen.value = false;
  emit('verify', {
    action: actionMap[modalMode.value],
    verification_status: modalMode.value === 'approve' ? 'verified' : 'unverified',
    note: modalNote.value.trim() || null,
    hide_active_jobs: modalMode.value === 'revoke' ? hideActiveJobs.value : false,
    restore_hidden_jobs: modalMode.value === 'approve' ? restoreHiddenJobs.value : false,
  });
};

const formatDate = (ds) => (ds ? new Date(ds).toLocaleString('vi-VN') : '—');
</script>

<style scoped>
.verification-review {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  padding: 1.5rem;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.review-title {
  margin: 0 0 1rem;
  font-size: 1.05rem;
  font-weight: 700;
  color: #0f172a;
}

.state-box {
  display: flex;
  flex-direction: column;
  gap: 0.85rem;
}

.state-badge {
  display: inline-block;
  align-self: flex-start;
  padding: 0.3rem 0.75rem;
  border-radius: 9999px;
  font-size: 0.8rem;
  font-weight: 700;
}

.state-badge.verified {
  background: #dcfce7;
  color: #166534;
}

.state-badge.pending {
  background: #fef3c7;
  color: #92400e;
}

.state-badge.revoked {
  background: #fee2e2;
  color: #991b1b;
}

.state-meta p,
.last-note {
  margin: 0 0 0.35rem;
  font-size: 0.85rem;
  color: #475569;
  line-height: 1.4;
}

.action-buttons {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}

.btn-action {
  width: 100%;
  padding: 0.6rem 1rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  font-weight: 700;
  cursor: pointer;
  border: none;
}

.btn-action:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.approve-btn {
  background: #16a34a;
  color: #ffffff;
}

.approve-btn:hover:not(:disabled) {
  background: #15803d;
}

.warn-btn {
  background: #fffbeb;
  color: #b45309;
  border: 1px solid #fcd34d;
}

.warn-btn:hover:not(:disabled) {
  background: #fef3c7;
}

.revoke-btn {
  background: #dc2626;
  color: #ffffff;
}

.revoke-btn:hover:not(:disabled) {
  background: #b91c1c;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 60;
  background: rgba(15, 23, 42, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}

.modal-card {
  background: #ffffff;
  border-radius: 0.75rem;
  width: 100%;
  max-width: 480px;
  padding: 1.5rem;
  box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15);
  display: flex;
  flex-direction: column;
  gap: 0.85rem;
}

.modal-title {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 700;
  color: #0f172a;
}

.modal-subtitle {
  margin: 0;
  font-size: 0.875rem;
  color: #475569;
}

.revoke-warning {
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #991b1b;
  padding: 0.65rem 0.85rem;
  border-radius: 0.375rem;
  font-size: 0.8125rem;
}

.modal-field {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.field-label {
  font-size: 0.85rem;
  font-weight: 600;
  color: #1e293b;
}

.modal-textarea {
  width: 100%;
  padding: 0.55rem 0.75rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  resize: vertical;
}

.checkbox-row {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
  font-size: 0.85rem;
  color: #334155;
  cursor: pointer;
}

.restore-box {
  background: #f0fdf4;
  border: 1px solid #bbf7d0;
  border-radius: 0.375rem;
  padding: 0.65rem 0.85rem;
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.restore-hint {
  margin: 0;
  font-size: 0.75rem;
  color: #166534;
  padding-left: 1.35rem;
}

.modal-error {
  color: #dc2626;
  font-size: 0.8125rem;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.65rem;
}

.btn-cancel {
  background: #f1f5f9;
  color: #475569;
  border: 1px solid #cbd5e1;
  padding: 0.5rem 1rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  font-weight: 500;
  cursor: pointer;
}

.btn-confirm {
  color: #ffffff;
  border: none;
  padding: 0.5rem 1rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-confirm.primary {
  background: #16a34a;
}

.btn-confirm.warning {
  background: #d97706;
}

.btn-confirm.danger {
  background: #dc2626;
}

.btn-confirm:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
</style>
