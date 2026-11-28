<template>
  <div class="admin-companies-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">Các doanh nghiệp</h1>
        <p class="page-subtitle">
          Quản lý xác minh, theo dõi chỉ số vi phạm và thu hồi quyền đăng tin của doanh nghiệp
        </p>
      </div>
      <button @click="loadCompanies" class="btn-refresh">🔄 Làm mới</button>
    </div>

    <!-- Thanh 2 Tab -->
    <div class="tabs-bar">
      <button
        type="button"
        @click="switchTab('unverified')"
        :class="['tab-btn', { active: activeTab === 'unverified' }]"
      >
        Chờ duyệt / Chưa xác minh ({{ summary.unverified_total }})
      </button>
      <button
        type="button"
        @click="switchTab('verified')"
        :class="['tab-btn', { active: activeTab === 'verified' }]"
      >
        Đã xác minh ({{ summary.verified_total }})
      </button>
    </div>

    <!-- Thanh tìm kiếm & sắp xếp -->
    <div class="toolbar-card">
      <input
        v-model="searchQuery"
        type="text"
        placeholder="Tìm theo tên công ty, email hoặc tên đại diện..."
        class="search-input"
        @keyup.enter="loadCompanies"
      />
      <select v-model="sortBy" @change="loadCompanies" class="sort-select">
        <option value="newest">Mới nhất</option>
        <option value="oldest">Cũ nhất</option>
        <option value="violations_desc">Nhiều tin vi phạm nhất</option>
      </select>
      <button type="button" @click="loadCompanies" class="btn-filter">Tìm kiếm</button>
    </div>

    <div v-if="actionSuccess" class="success-banner">{{ actionSuccess }}</div>
    <ErrorBanner v-if="error" :message="error" />

    <div v-if="loading" class="state-panel loading">Đang tải danh sách doanh nghiệp...</div>

    <div v-else-if="companies.length" class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Doanh nghiệp</th>
            <th>Trạng thái xác minh</th>
            <th>Thống kê tin đăng &amp; vi phạm</th>
            <th>Ngày tạo</th>
            <th class="text-right">Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="c in companies" :key="c.id">
            <td>
              <div class="company-cell">
                <strong class="company-name">{{ c.company_name }}</strong>
                <span class="company-email">{{ c.user?.email || '—' }}</span>
                <a v-if="c.website_url" :href="c.website_url" target="_blank" class="link-site">
                  {{ c.website_url }} ↗
                </a>
              </div>
            </td>
            <td>
              <div class="status-cell">
                <StatusBadge :status="c.verification_status" domain="verification" />
                <span :class="['sub-badge', reqBadgeClass(c.verification_request_status)]">
                  {{ reqStatusLabel(c.verification_request_status) }}
                </span>
                <span class="doc-count-text">
                  📎 {{ c.documents_count ?? 0 }} tài liệu
                  <span v-if="c.verification_submitted_at">
                    • Gửi: {{ formatDate(c.verification_submitted_at) }}
                  </span>
                </span>
                <p v-if="c.verification_status === 'unverified' && c.verification_note" class="note-preview">
                  Lý do: {{ c.verification_note }}
                </p>
              </div>
            </td>
            <td>
              <div class="metrics-wrap">
                <span class="metric-chip">Tổng: <strong>{{ c.jobs_total ?? 0 }}</strong></span>
                <span class="metric-chip active">Hoạt động: <strong>{{ c.active_jobs_count ?? 0 }}</strong></span>
                <span :class="['metric-chip', { danger: (c.hidden_jobs_count ?? 0) > 0 }]">
                  Vi phạm/Ẩn: <strong>{{ c.hidden_jobs_count ?? 0 }}</strong>
                </span>
                <span class="metric-chip">Từ chối: <strong>{{ c.rejected_jobs_count ?? 0 }}</strong></span>
              </div>
            </td>
            <td class="text-sm text-muted">
              {{ formatDate(c.created_at) }}
            </td>
            <td class="text-right">
              <div class="actions-cell">
                <router-link :to="`/admin/companies/${c.id}`" class="btn-inspect">
                  Chi tiết
                </router-link>
                <button
                  v-if="c.verification_status === 'verified'"
                  type="button"
                  @click="openQuickModal(c, 'unverified')"
                  class="btn-revoke"
                >
                  Thu hồi xác minh
                </button>
                <button
                  v-else
                  type="button"
                  @click="openQuickModal(c, 'verified')"
                  class="btn-approve"
                >
                  Duyệt xác minh
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <EmptyState v-else text="Không có doanh nghiệp nào trong danh sách này." />

    <!-- Modal Đổi trạng thái nhanh -->
    <div v-if="modalOpen" class="modal-overlay" @click.self="closeQuickModal">
      <div class="modal-card">
        <h3 class="modal-title">
          {{ modalTargetStatus === 'unverified' ? 'Thu hồi xác minh doanh nghiệp' : 'Xác minh doanh nghiệp' }}
        </h3>
        <p class="modal-subtitle">
          Doanh nghiệp: <strong>{{ modalCompany?.company_name }}</strong>
        </p>

        <div v-if="modalTargetStatus === 'unverified'" class="warning-box">
          Doanh nghiệp sẽ không thể đăng tin mới hoặc xem CV ứng viên mới sau khi bị thu hồi xác minh.
        </div>

        <div class="modal-field">
          <label class="field-label">
            {{ modalTargetStatus === 'unverified' ? 'Lý do thu hồi (Bắt buộc):' : 'Ghi chú xác minh (Tùy chọn):' }}
          </label>
          <textarea
            v-model="modalNote"
            rows="3"
            class="modal-textarea"
            :placeholder="modalTargetStatus === 'unverified' ? 'Nhập lý do thu hồi xác minh...' : 'Ghi chú đối chiếu hồ sơ...'"
          ></textarea>
        </div>

        <label v-if="modalTargetStatus === 'unverified'" class="checkbox-row">
          <input type="checkbox" v-model="modalHideActiveJobs" />
          <span>
            Tạm ẩn toàn bộ tin đang hoạt động của doanh nghiệp này
            (<strong>{{ modalCompany?.active_jobs_count ?? 0 }}</strong> tin)
          </span>
        </label>

        <div
          v-if="modalTargetStatus === 'verified' && (modalCompany?.revoked_hidden_jobs_count ?? 0) > 0"
          class="restore-box"
        >
          <label class="checkbox-row">
            <input type="checkbox" v-model="modalRestoreHiddenJobs" />
            <span>
              Tự động hiển thị lại <strong>{{ modalCompany.revoked_hidden_jobs_count }}</strong> tin tuyển dụng đã duyệt còn hiệu lực bị tạm ẩn khi thu hồi xác minh
            </span>
          </label>
          <p class="restore-hint">
            Các tin bị ẩn riêng lẻ do vi phạm nội dung hoặc đã quá hạn nộp hồ sơ sẽ không bị mở lại.
          </p>
        </div>

        <div v-if="modalError" class="modal-error">{{ modalError }}</div>

        <div class="modal-actions">
          <button type="button" @click="closeQuickModal" :disabled="submitting" class="btn-cancel">
            Hủy
          </button>
          <button
            type="button"
            @click="submitQuickVerify"
            :disabled="submitting || (modalTargetStatus === 'unverified' && !modalNote.trim())"
            :class="['btn-confirm', modalTargetStatus === 'unverified' ? 'danger' : 'primary']"
          >
            {{ submitting ? 'Đang xử lý...' : 'Xác nhận' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { adminApi } from '@/services/adminApi';
import StatusBadge from '@/components/common/StatusBadge.vue';
import EmptyState from '@/components/common/EmptyState.vue';
import ErrorBanner from '@/components/common/ErrorBanner.vue';

const activeTab = ref('unverified');
const searchQuery = ref('');
const sortBy = ref('newest');
const companies = ref([]);
const summary = ref({ unverified_total: 0, verified_total: 0 });
const loading = ref(true);
const error = ref('');
const actionSuccess = ref('');

const modalOpen = ref(false);
const modalCompany = ref(null);
const modalTargetStatus = ref('verified');
const modalNote = ref('');
const modalHideActiveJobs = ref(true);
const modalRestoreHiddenJobs = ref(true);
const modalError = ref('');
const submitting = ref(false);

const loadCompanies = async () => {
  loading.value = true;
  error.value = '';
  try {
    const res = await adminApi.listCompanies({
      verification_status: activeTab.value,
      search: searchQuery.value.trim(),
      sort: sortBy.value,
      page_size: 30,
    });
    const data = res.data || {};
    companies.value = data.items || [];
    summary.value = data.summary || { unverified_total: 0, verified_total: 0 };
  } catch (err) {
    error.value = err.message || 'Không thể tải danh sách doanh nghiệp.';
  } finally {
    loading.value = false;
  }
};

const switchTab = (tab) => {
  if (activeTab.value === tab) return;
  activeTab.value = tab;
  actionSuccess.value = '';
  loadCompanies();
};

const openQuickModal = (company, targetStatus) => {
  modalCompany.value = company;
  modalTargetStatus.value = targetStatus;
  modalNote.value = targetStatus === 'verified' ? 'Hồ sơ doanh nghiệp hợp lệ.' : '';
  modalHideActiveJobs.value = true;
  modalRestoreHiddenJobs.value = true;
  modalError.value = '';
  modalOpen.value = true;
};

const closeQuickModal = () => {
  if (submitting.value) return;
  modalOpen.value = false;
  modalCompany.value = null;
};

const submitQuickVerify = async () => {
  if (!modalCompany.value) return;
  if (modalTargetStatus.value === 'unverified' && !modalNote.value.trim()) {
    modalError.value = 'Vui lòng nhập lý do thu hồi xác minh.';
    return;
  }

  submitting.value = true;
  modalError.value = '';
  try {
    const res = await adminApi.verifyCompany(modalCompany.value.id, {
      action: modalTargetStatus.value === 'verified' ? 'approve' : 'reject',
      verification_status: modalTargetStatus.value,
      note: modalNote.value.trim() || null,
      hide_active_jobs: modalTargetStatus.value === 'unverified' ? modalHideActiveJobs.value : false,
      restore_hidden_jobs: modalTargetStatus.value === 'verified' ? modalRestoreHiddenJobs.value : false,
    });
    const hiddenAffected = res.data?.hidden_jobs_affected ?? 0;
    const restoredCount = res.data?.restored_jobs_count ?? 0;
    actionSuccess.value =
      modalTargetStatus.value === 'verified'
        ? restoredCount > 0
          ? `Đã phê duyệt xác minh doanh nghiệp "${modalCompany.value.company_name}" và tự động hiển thị lại ${restoredCount} tin tuyển dụng còn hiệu lực.`
          : `Đã xác minh doanh nghiệp "${modalCompany.value.company_name}".`
        : `Đã thu hồi xác minh "${modalCompany.value.company_name}"${hiddenAffected > 0 ? ` và tạm ẩn ${hiddenAffected} tin đang hoạt động` : ''}.`;
    modalOpen.value = false;
    await loadCompanies();
  } catch (err) {
    modalError.value = err.message || 'Cập nhật thất bại.';
  } finally {
    submitting.value = false;
  }
};

const formatDate = (ds) => (ds ? new Date(ds).toLocaleDateString('vi-VN') : '—');

const reqStatusLabel = (s) => {
  const map = {
    not_submitted: 'Chưa gửi hồ sơ',
    pending: 'Chờ duyệt',
    needs_supplement: 'Cần bổ sung',
    rejected: 'Từ chối',
    approved: 'Đã xác minh',
  };
  return map[s] || 'Chưa gửi hồ sơ';
};

const reqBadgeClass = (s) => {
  if (s === 'pending') return 'new';
  if (s === 'needs_supplement') return 'supplement';
  if (s === 'rejected') return 'revoked';
  if (s === 'approved') return 'approved';
  return 'muted';
};

onMounted(loadCompanies);
</script>

<style scoped>
.admin-companies-page {
  max-width: 1120px;
}

.page-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.25rem;
}

.page-title {
  font-size: 1.5rem;
  font-weight: 800;
  color: #0f172a;
  margin: 0;
}

.page-subtitle {
  font-size: 0.875rem;
  color: #64748b;
  margin: 0.25rem 0 0;
}

.btn-refresh {
  background-color: #f1f5f9;
  border: 1px solid #cbd5e1;
  padding: 0.45rem 0.85rem;
  border-radius: 0.375rem;
  font-size: 0.8125rem;
  font-weight: 600;
  cursor: pointer;
}

.tabs-bar {
  display: flex;
  gap: 0.5rem;
  border-bottom: 2px solid #e2e8f0;
  margin-bottom: 1rem;
}

.tab-btn {
  padding: 0.65rem 1.1rem;
  background: transparent;
  border: none;
  border-bottom: 2px solid transparent;
  margin-bottom: -2px;
  font-size: 0.875rem;
  font-weight: 600;
  color: #64748b;
  cursor: pointer;
}

.tab-btn.active {
  color: #0284c7;
  border-bottom-color: #0284c7;
}

.toolbar-card {
  display: flex;
  flex-wrap: wrap;
  gap: 0.65rem;
  margin-bottom: 1rem;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  padding: 0.85rem 1rem;
  border-radius: 0.5rem;
}

.search-input {
  flex: 1;
  min-width: 220px;
  padding: 0.45rem 0.75rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.375rem;
  font-size: 0.875rem;
}

.sort-select {
  padding: 0.45rem 0.75rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  background: #ffffff;
}

.btn-filter {
  background: #0284c7;
  color: #ffffff;
  border: none;
  padding: 0.45rem 1rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
}

.success-banner {
  background: #f0fdf4;
  border: 1px solid #bbf7d0;
  color: #166534;
  padding: 0.75rem 1rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  margin-bottom: 1rem;
}

.state-panel.loading {
  padding: 2rem;
  text-align: center;
  border-radius: 0.5rem;
  color: #0284c7;
  background: #f0f9ff;
}

.table-wrap {
  background-color: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  overflow-x: auto;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.data-table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
  font-size: 0.875rem;
}

.data-table th {
  background-color: #f8fafc;
  padding: 0.85rem 1rem;
  color: #475569;
  font-weight: 700;
  border-bottom: 1px solid #e2e8f0;
}

.data-table td {
  padding: 0.85rem 1rem;
  border-bottom: 1px solid #f1f5f9;
  vertical-align: top;
}

.company-cell {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.company-name {
  color: #0f172a;
  font-size: 0.95rem;
}

.company-email {
  font-size: 0.8rem;
  color: #64748b;
}

.link-site {
  color: #0284c7;
  text-decoration: none;
  font-size: 0.78rem;
}

.status-cell {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.35rem;
}

.sub-badge {
  padding: 0.15rem 0.55rem;
  border-radius: 9999px;
  font-size: 0.72rem;
  font-weight: 700;
}

.sub-badge.new {
  background: #fef3c7;
  color: #92400e;
}

.sub-badge.revoked {
  background: #fee2e2;
  color: #991b1b;
}

.sub-badge.supplement {
  background: #ffedd5;
  color: #9a3412;
}

.sub-badge.approved {
  background: #dcfce7;
  color: #166534;
}

.sub-badge.muted {
  background: #f1f5f9;
  color: #64748b;
}

.doc-count-text {
  font-size: 0.75rem;
  color: #475569;
}

.note-preview {
  margin: 0;
  font-size: 0.75rem;
  color: #64748b;
  max-width: 220px;
}

.metrics-wrap {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  max-width: 260px;
}

.metric-chip {
  padding: 0.18rem 0.5rem;
  border-radius: 0.25rem;
  font-size: 0.75rem;
  background: #f1f5f9;
  color: #334155;
}

.metric-chip.active {
  background: #dcfce7;
  color: #166534;
}

.metric-chip.danger {
  background: #fee2e2;
  color: #b91c1c;
  font-weight: 700;
}

.text-right {
  text-align: right;
}

.text-muted {
  color: #64748b;
}

.text-sm {
  font-size: 0.8125rem;
}

.actions-cell {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.45rem;
}

.btn-inspect {
  background-color: #f8fafc;
  color: #334155;
  border: 1px solid #cbd5e1;
  padding: 0.35rem 0.7rem;
  border-radius: 0.375rem;
  font-size: 0.8rem;
  font-weight: 600;
  text-decoration: none;
}

.btn-revoke {
  background-color: #fef2f2;
  color: #dc2626;
  border: 1px solid #fecaca;
  padding: 0.35rem 0.7rem;
  border-radius: 0.375rem;
  font-size: 0.8rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-approve {
  background-color: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
  padding: 0.35rem 0.7rem;
  border-radius: 0.375rem;
  font-size: 0.8rem;
  font-weight: 600;
  cursor: pointer;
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
  font-size: 1.15rem;
  font-weight: 700;
  color: #0f172a;
}

.modal-subtitle {
  margin: 0;
  font-size: 0.875rem;
  color: #475569;
}

.warning-box {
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
  margin-top: 0.25rem;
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
  background: #0284c7;
}

.btn-confirm.danger {
  background: #dc2626;
}

.btn-confirm:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
</style>
