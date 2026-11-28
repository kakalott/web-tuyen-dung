<template>
  <div class="company-profile-page">
    <h1 class="page-title">Hồ sơ &amp; Xác minh Doanh nghiệp</h1>

    <div v-if="loading" class="state-panel loading">Đang tải hồ sơ...</div>
    <div v-else-if="error" class="state-panel error">{{ error }}</div>

    <div v-else class="page-content">
      <!-- Banner Cảnh báo Xác minh -->
      <CompanyVerificationBanner
        :status="profile.verification_status"
        :note="profile.verification_note"
        :verified-by="profile.verified_by"
        :request-status="profile.verification_request_status"
      />

      <!-- KHỐI 1: THÔNG TIN & PHÁP LÝ DOANH NGHIỆP -->
      <div class="card">
        <h2 class="section-heading">1. Thông tin &amp; Pháp lý doanh nghiệp</h2>
        <div v-if="successMsg" class="success-banner">{{ successMsg }}</div>

        <form @submit.prevent="handleUpdate" class="profile-form">
          <div class="form-group">
            <label>Tên Công ty <span class="required">*</span></label>
            <input
              type="text"
              v-model="form.company_name"
              required
              class="input-field"
              placeholder="Ví dụ: Công ty TNHH Công nghệ Alpha"
            />
          </div>

          <div class="form-row">
            <div class="form-group">
              <label>Mã số thuế <span class="required">*</span></label>
              <input
                type="text"
                v-model="form.tax_code"
                class="input-field"
                placeholder="Ví dụ: 0312345678"
              />
            </div>

            <div class="form-group">
              <label>Người đại diện pháp luật <span class="required">*</span></label>
              <input
                type="text"
                v-model="form.legal_representative"
                class="input-field"
                placeholder="Ví dụ: Nguyễn Văn A"
              />
            </div>
          </div>

          <div class="form-group">
            <label>Địa chỉ trụ sở <span class="required">*</span></label>
            <input
              type="text"
              v-model="form.address"
              class="input-field"
              placeholder="Số nhà, đường, phường/xã, quận/huyện, tỉnh/thành phố"
            />
          </div>

          <div class="form-group">
            <label>Website</label>
            <input
              type="url"
              v-model="form.website_url"
              class="input-field"
              placeholder="https://example.com"
            />
          </div>

          <div class="form-group">
            <label>Mô tả Công ty</label>
            <textarea
              v-model="form.description"
              rows="4"
              class="input-field"
              placeholder="Giới thiệu về lĩnh vực hoạt động, văn hóa công ty, chế độ đãi ngộ..."
            ></textarea>
          </div>

          <div class="form-group status-readonly">
            <label>Trạng thái xác minh hiện tại:</label>
            <div class="status-display">
              <StatusBadge :status="profile.verification_status || 'unverified'" domain="verification" />
              <span class="req-status-pill">
                Quy trình: {{ requestStatusLabel(profile.verification_request_status) }}
              </span>
            </div>
          </div>

          <button type="submit" class="btn-primary" :disabled="submitting">
            {{ submitting ? 'Đang lưu...' : 'Lưu thông tin cơ bản' }}
          </button>
        </form>
      </div>

      <!-- KHỐI 2: HỒ SƠ XÁC MINH & GIẤY TỜ PHÁP LÝ -->
      <div class="card">
        <h2 class="section-heading">2. Hồ sơ xác minh &amp; Giấy tờ pháp lý</h2>
        <p class="section-desc">
          Mỗi doanh nghiệp có 1 bộ hồ sơ xác minh duy nhất. Tải lên tối đa 5 tệp (PDF, JPG, PNG; tối đa 5MB/tệp).
        </p>

        <div v-if="docError" class="error-banner">{{ docError }}</div>
        <div v-if="docSuccess" class="success-banner">{{ docSuccess }}</div>

        <!-- Khu vực upload tài liệu (khóa khi đã approved) -->
        <div v-if="!isApprovedLocked" class="upload-box">
          <select v-model="newDocType" class="select-field">
            <option value="business_license">Giấy phép ĐKKD</option>
            <option value="tax_certificate">Giấy chứng nhận ĐKT</option>
            <option value="authorization_letter">Giấy ủy quyền</option>
            <option value="other">Tài liệu bổ sung khác</option>
          </select>
          <input
            ref="docFileInput"
            type="file"
            accept=".pdf,.jpg,.jpeg,.png"
            @change="handleFileSelect"
            class="file-input"
          />
          <button
            type="button"
            @click="handleUploadDoc"
            :disabled="!selectedDocFile || uploadingDoc"
            class="btn-outline-primary"
          >
            {{ uploadingDoc ? 'Đang tải...' : '+ Tải lên giấy tờ' }}
          </button>
        </div>
        <p v-else class="locked-note">
          🔒 Hồ sơ đã được phê duyệt nên giấy tờ pháp lý được khóa để đảm bảo tính toàn vẹn.
        </p>

        <!-- Danh sách tài liệu đã tải -->
        <div v-if="!documents.length" class="empty-docs">
          Chưa có giấy tờ pháp lý nào được tải lên.
        </div>
        <div v-else class="docs-list">
          <div v-for="doc in documents" :key="doc.id" class="doc-row">
            <div class="doc-info">
              <span class="doc-type-pill">{{ docTypeLabel(doc.document_type) }}</span>
              <strong class="doc-name">{{ doc.original_filename }}</strong>
              <span class="doc-meta">{{ formatSize(doc.file_size) }}</span>
            </div>
            <div class="doc-actions">
              <button type="button" @click="handleViewDoc(doc.id)" class="btn-sm">
                Xem
              </button>
              <button
                v-if="!isApprovedLocked"
                type="button"
                @click="handleDeleteDoc(doc.id)"
                class="btn-sm-danger"
              >
                Xóa
              </button>
            </div>
          </div>
        </div>

        <!-- Nút gửi / gửi lại hồ sơ xác minh -->
        <div v-if="!isApprovedLocked" class="submit-verification-bar">
          <button
            type="button"
            @click="handleSubmitVerification"
            :disabled="submittingVerification"
            class="btn-submit-verification"
          >
            {{
              submittingVerification
                ? 'Đang gửi hồ sơ...'
                : profile.verification_request_status === 'not_submitted'
                  ? '📤 Gửi yêu cầu xác minh'
                  : '🔄 Cập nhật & Gửi lại hồ sơ'
            }}
          </button>
        </div>
      </div>

      <!-- KHỐI 3: LỊCH SỬ XÉT DUYỆT -->
      <div class="card">
        <h2 class="section-heading">3. Lịch sử xử lý hồ sơ xác minh</h2>
        <div v-if="!histories.length" class="empty-docs">
          Chưa có lịch sử gửi hoặc xét duyệt hồ sơ.
        </div>
        <ul v-else class="history-list">
          <li v-for="h in histories" :key="h.id" class="history-item">
            <div class="history-top">
              <span class="history-action">{{ historyActionLabel(h.action) }}</span>
              <span class="history-time">{{ formatDate(h.created_at) }}</span>
            </div>
            <p class="history-detail">
              Trạng thái: <strong>{{ requestStatusLabel(h.to_status) }}</strong>
              <span v-if="h.actor_name"> • Thực hiện bởi: {{ h.actor_name }}</span>
            </p>
            <p v-if="h.note" class="history-note">Ghi chú: {{ h.note }}</p>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { companyApi } from '@/services/companyApi';
import CompanyVerificationBanner from '@/components/company/CompanyVerificationBanner.vue';
import StatusBadge from '@/components/common/StatusBadge.vue';

const profile = ref({});
const form = ref({
  company_name: '',
  website_url: '',
  description: '',
  tax_code: '',
  legal_representative: '',
  address: '',
});
const loading = ref(true);
const submitting = ref(false);
const error = ref('');
const successMsg = ref('');

const docFileInput = ref(null);
const selectedDocFile = ref(null);
const newDocType = ref('business_license');
const uploadingDoc = ref(false);
const submittingVerification = ref(false);
const docError = ref('');
const docSuccess = ref('');

const documents = computed(() => profile.value.documents || []);
const histories = computed(() => profile.value.verification_histories || []);
const isApprovedLocked = computed(
  () =>
    profile.value.verification_status === 'verified' &&
    profile.value.verification_request_status === 'approved'
);

const loadProfile = async () => {
  loading.value = true;
  error.value = '';
  try {
    const res = await companyApi.getProfile();
    profile.value = res.data?.company || res.data || {};
    form.value = {
      company_name: profile.value.company_name || '',
      website_url: profile.value.website_url || '',
      description: profile.value.description || '',
      tax_code: profile.value.tax_code || '',
      legal_representative: profile.value.legal_representative || '',
      address: profile.value.address || '',
    };
  } catch (err) {
    error.value = err.message || 'Lỗi tải hồ sơ doanh nghiệp.';
  } finally {
    loading.value = false;
  }
};

onMounted(loadProfile);

const handleUpdate = async () => {
  submitting.value = true;
  successMsg.value = '';
  try {
    const res = await companyApi.updateProfile(form.value);
    profile.value = res.data?.company || res.data || profile.value;
    successMsg.value = 'Cập nhật thông tin doanh nghiệp thành công!';
    setTimeout(() => (successMsg.value = ''), 3500);
  } catch (err) {
    alert(err.message || 'Cập nhật thất bại. Vui lòng kiểm tra lại.');
  } finally {
    submitting.value = false;
  }
};

const handleFileSelect = (e) => {
  docError.value = '';
  selectedDocFile.value = e.target.files?.[0] || null;
};

const handleUploadDoc = async () => {
  if (!selectedDocFile.value) return;
  uploadingDoc.value = true;
  docError.value = '';
  docSuccess.value = '';
  try {
    await companyApi.uploadDocument(selectedDocFile.value, newDocType.value);
    selectedDocFile.value = null;
    if (docFileInput.value) docFileInput.value.value = '';
    docSuccess.value = 'Đã tải lên giấy tờ pháp lý thành công.';
    await loadProfile();
  } catch (err) {
    docError.value = err.message || 'Tải lên tài liệu thất bại.';
  } finally {
    uploadingDoc.value = false;
  }
};

const handleDeleteDoc = async (docId) => {
  docError.value = '';
  try {
    await companyApi.deleteDocument(docId);
    await loadProfile();
  } catch (err) {
    docError.value = err.message || 'Không thể xóa tài liệu.';
  }
};

const handleViewDoc = async (docId) => {
  try {
    const blob = await companyApi.viewDocumentBlob(docId);
    const url = window.URL.createObjectURL(blob);
    window.open(url, '_blank');
    setTimeout(() => window.URL.revokeObjectURL(url), 10000);
  } catch {
    docError.value = 'Không thể mở tệp tài liệu.';
  }
};

const handleSubmitVerification = async () => {
  submittingVerification.value = true;
  docError.value = '';
  docSuccess.value = '';
  try {
    const res = await companyApi.submitVerification(form.value);
    profile.value = res.data?.company || res.data || profile.value;
    docSuccess.value = 'Đã gửi hồ sơ xác minh doanh nghiệp cho Admin kiểm duyệt!';
  } catch (err) {
    if (err.fields) {
      const firstErr = Object.values(err.fields).flat()[0];
      docError.value = firstErr || err.message;
    } else {
      docError.value = err.message || 'Gửi yêu cầu xác minh thất bại.';
    }
  } finally {
    submittingVerification.value = false;
  }
};

const requestStatusLabel = (s) => {
  const map = {
    not_submitted: 'Chưa gửi hồ sơ',
    pending: 'Đang chờ kiểm duyệt',
    needs_supplement: 'Cần bổ sung hồ sơ',
    rejected: 'Bị từ chối',
    approved: 'Đã phê duyệt',
  };
  return map[s] || s || 'Chưa gửi hồ sơ';
};

const docTypeLabel = (t) => {
  const map = {
    business_license: 'Giấy phép ĐKKD',
    tax_certificate: 'Giấy CN ĐKT',
    authorization_letter: 'Giấy ủy quyền',
    other: 'Tài liệu khác',
  };
  return map[t] || t;
};

const historyActionLabel = (a) => {
  const map = {
    submitted: 'Gửi hồ sơ lần đầu',
    resubmitted: 'Cập nhật & gửi lại hồ sơ',
    approved: 'Admin phê duyệt',
    needs_supplement: 'Admin yêu cầu bổ sung',
    rejected: 'Admin từ chối',
    revoked: 'Admin thu hồi xác minh',
  };
  return map[a] || a;
};

const formatSize = (bytes) => {
  if (!bytes) return '0 KB';
  return `${Math.max(1, Math.round(bytes / 1024))} KB`;
};

const formatDate = (ds) => (ds ? new Date(ds).toLocaleString('vi-VN') : '—');
</script>

<style scoped>
.company-profile-page {
  max-width: 860px;
}

.page-title {
  font-size: 1.5rem;
  font-weight: 700;
  color: #0f172a;
  margin-bottom: 1.25rem;
}

.page-content {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
}

.card {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  padding: 1.5rem;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.section-heading {
  margin: 0 0 0.75rem;
  font-size: 1.1rem;
  font-weight: 700;
  color: #0f172a;
}

.section-desc {
  margin: 0 0 1rem;
  font-size: 0.85rem;
  color: #64748b;
}

.profile-form {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.form-row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1rem;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.form-group label {
  font-size: 0.875rem;
  font-weight: 600;
  color: #334155;
}

.required {
  color: #dc2626;
}

.input-field,
.select-field {
  padding: 0.55rem 0.8rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  outline: none;
  background: #ffffff;
}

.input-field:focus {
  border-color: #0284c7;
}

.status-readonly {
  background-color: #f8fafc;
  padding: 0.85rem;
  border-radius: 0.375rem;
  border: 1px dashed #cbd5e1;
}

.status-display {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
  margin-top: 0.25rem;
}

.req-status-pill {
  font-size: 0.8rem;
  font-weight: 600;
  color: #475569;
  background: #e2e8f0;
  padding: 0.18rem 0.6rem;
  border-radius: 9999px;
}

.btn-primary {
  background-color: #0284c7;
  color: #ffffff;
  border: none;
  padding: 0.6rem 1.35rem;
  border-radius: 0.375rem;
  font-weight: 600;
  cursor: pointer;
  align-self: flex-start;
}

.btn-primary:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.upload-box {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.65rem;
  padding: 0.85rem;
  background: #f8fafc;
  border: 1px dashed #cbd5e1;
  border-radius: 0.5rem;
  margin-bottom: 1rem;
}

.file-input {
  flex: 1;
  min-width: 200px;
  font-size: 0.85rem;
}

.btn-outline-primary {
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
  padding: 0.48rem 0.9rem;
  border-radius: 0.375rem;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-outline-primary:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.locked-note {
  background: #f0fdf4;
  color: #166534;
  padding: 0.65rem 0.9rem;
  border-radius: 0.375rem;
  font-size: 0.85rem;
  margin-bottom: 1rem;
}

.empty-docs {
  font-size: 0.85rem;
  color: #94a3b8;
  padding: 0.5rem 0;
}

.docs-list {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}

.doc-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.75rem;
  padding: 0.65rem 0.85rem;
  border: 1px solid #e2e8f0;
  border-radius: 0.375rem;
}

.doc-info {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.doc-type-pill {
  background: #e0f2fe;
  color: #0369a1;
  font-size: 0.75rem;
  font-weight: 700;
  padding: 0.15rem 0.5rem;
  border-radius: 0.25rem;
}

.doc-name {
  font-size: 0.875rem;
  color: #0f172a;
}

.doc-meta {
  font-size: 0.78rem;
  color: #64748b;
}

.doc-actions {
  display: flex;
  gap: 0.45rem;
}

.btn-sm {
  background: #f8fafc;
  border: 1px solid #cbd5e1;
  color: #334155;
  padding: 0.3rem 0.65rem;
  border-radius: 0.375rem;
  font-size: 0.8rem;
  cursor: pointer;
}

.btn-sm-danger {
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #dc2626;
  padding: 0.3rem 0.65rem;
  border-radius: 0.375rem;
  font-size: 0.8rem;
  cursor: pointer;
}

.submit-verification-bar {
  margin-top: 1.25rem;
  padding-top: 1rem;
  border-top: 1px solid #e2e8f0;
  display: flex;
  justify-content: flex-end;
}

.btn-submit-verification {
  background: #16a34a;
  color: #ffffff;
  border: none;
  padding: 0.65rem 1.35rem;
  border-radius: 0.375rem;
  font-size: 0.9rem;
  font-weight: 700;
  cursor: pointer;
}

.btn-submit-verification:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.history-list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
}

.history-item {
  padding: 0.75rem 0.9rem;
  border-left: 3px solid #0284c7;
  background: #f8fafc;
  border-radius: 0.25rem;
}

.history-top {
  display: flex;
  justify-content: space-between;
  font-size: 0.85rem;
  margin-bottom: 0.2rem;
}

.history-action {
  font-weight: 700;
  color: #0f172a;
}

.history-time {
  color: #64748b;
  font-size: 0.78rem;
}

.history-detail,
.history-note {
  margin: 0.2rem 0 0;
  font-size: 0.82rem;
  color: #475569;
}

.success-banner {
  background-color: #dcfce7;
  color: #166534;
  padding: 0.75rem 1rem;
  border-radius: 0.375rem;
  border: 1px solid #bbf7d0;
  margin-bottom: 1rem;
  font-size: 0.875rem;
}

.error-banner {
  background-color: #fef2f2;
  color: #b91c1c;
  padding: 0.75rem 1rem;
  border-radius: 0.375rem;
  border: 1px solid #fecaca;
  margin-bottom: 1rem;
  font-size: 0.875rem;
}

.state-panel {
  padding: 2rem;
  text-align: center;
  border-radius: 0.5rem;
}

.state-panel.loading {
  background: #f0f9ff;
  color: #0284c7;
}

.state-panel.error {
  background: #fef2f2;
  color: #b91c1c;
}
</style>
