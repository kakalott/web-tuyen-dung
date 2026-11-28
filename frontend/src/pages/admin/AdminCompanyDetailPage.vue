<template>
  <div class="admin-company-detail-page">
    <div class="page-header">
      <router-link to="/admin/companies" class="back-link">← Quay lại danh sách</router-link>
      <h1 class="page-title">Chi tiết Hồ sơ Doanh nghiệp</h1>
    </div>

    <div v-if="loading" class="state-panel loading">Đang tải thông tin doanh nghiệp...</div>
    <div v-else-if="error" class="state-panel error">{{ error }}</div>

    <div v-else-if="company" class="detail-grid">
      <!-- Cột trái: Thông tin doanh nghiệp -->
      <div class="main-column">
        <div class="card">
          <div class="company-head">
            <h2 class="company-name">{{ company.company_name }}</h2>
            <StatusBadge :status="company.verification_status" domain="verification" />
          </div>

          <ul class="meta-list">
            <li>
              <span class="meta-label">Người đại diện (User):</span>
              <span class="meta-val">{{ company.user?.name || '—' }} ({{ company.user?.email || '—' }})</span>
            </li>
            <li>
              <span class="meta-label">Mã số thuế:</span>
              <span class="meta-val">{{ company.tax_code || 'Chưa cung cấp' }}</span>
            </li>
            <li>
              <span class="meta-label">Người đại diện pháp luật:</span>
              <span class="meta-val">{{ company.legal_representative || 'Chưa cung cấp' }}</span>
            </li>
            <li>
              <span class="meta-label">Địa chỉ trụ sở:</span>
              <span class="meta-val">{{ company.address || 'Chưa cung cấp' }}</span>
            </li>
            <li>
              <span class="meta-label">Website công ty:</span>
              <span class="meta-val">
                <a v-if="company.website_url" :href="company.website_url" target="_blank" class="link-site">
                  {{ company.website_url }} ↗
                </a>
                <span v-else>Chưa cung cấp</span>
              </span>
            </li>
            <li>
              <span class="meta-label">Ngày tạo hồ sơ:</span>
              <span class="meta-val">{{ formatDate(company.created_at) }}</span>
            </li>
            <li v-if="company.verified_at">
              <span class="meta-label">Thời điểm xác minh:</span>
              <span class="meta-val">{{ formatDate(company.verified_at) }}</span>
            </li>
          </ul>

          <div class="desc-section">
            <h4 class="desc-title">Mô tả giới thiệu công ty:</h4>
            <p class="desc-content">{{ company.description || 'Chưa có thông tin mô tả.' }}</p>
          </div>
        </div>

        <!-- Tài liệu pháp lý đính kèm -->
        <div class="card docs-card">
          <h3 class="desc-title">Tài liệu pháp lý đính kèm ({{ company.documents?.length || 0 }})</h3>
          <div v-if="!company.documents?.length" class="empty-jobs">
            Doanh nghiệp chưa tải lên tài liệu pháp lý nào.
          </div>
          <div v-else class="docs-list">
            <div v-for="doc in company.documents" :key="doc.id" class="doc-row">
              <div class="doc-info">
                <span class="doc-type-pill">{{ docTypeLabel(doc.document_type) }}</span>
                <strong>{{ doc.original_filename }}</strong>
              </div>
              <button type="button" @click="handleViewDoc(doc.id)" class="btn-view-doc">
                📄 Xem tài liệu
              </button>
            </div>
          </div>
        </div>

        <!-- Lịch sử xét duyệt -->
        <div class="card docs-card">
          <h3 class="desc-title">Lịch sử xét duyệt hồ sơ</h3>
          <div v-if="!company.verification_histories?.length" class="empty-jobs">
            Chưa có lịch sử xử lý.
          </div>
          <ul v-else class="history-list">
            <li v-for="h in company.verification_histories" :key="h.id" class="history-item">
              <div class="history-top">
                <strong>{{ h.action }}</strong>
                <span class="text-muted">{{ formatDate(h.created_at) }}</span>
              </div>
              <p class="history-sub">
                {{ h.from_status || '—' }} → {{ h.to_status }}
                <span v-if="h.actor_name"> • {{ h.actor_name }}</span>
              </p>
              <p v-if="h.note" class="history-note">{{ h.note }}</p>
            </li>
          </ul>
        </div>

        <!-- 4 thẻ thống kê hoạt động & vi phạm -->
        <div class="stats-grid">
          <div class="stat-box">
            <span class="stat-num">{{ company.jobs_total ?? 0 }}</span>
            <span class="stat-label">Tổng tin đăng</span>
          </div>
          <div class="stat-box active">
            <span class="stat-num">{{ company.active_jobs_count ?? 0 }}</span>
            <span class="stat-label">Đang hoạt động</span>
          </div>
          <div class="stat-box danger">
            <span class="stat-num">{{ company.hidden_jobs_count ?? 0 }}</span>
            <span class="stat-label">Tin vi phạm / Bị ẩn</span>
          </div>
          <div class="stat-box">
            <span class="stat-num">{{ company.rejected_jobs_count ?? 0 }}</span>
            <span class="stat-label">Tin bị từ chối</span>
          </div>
        </div>

        <!-- Bảng tin tuyển dụng gần đây của doanh nghiệp -->
        <div class="card recent-jobs-card">
          <h3 class="desc-title">Danh sách tin tuyển dụng gần đây</h3>
          <div v-if="!company.recent_jobs?.length" class="empty-jobs">
            Doanh nghiệp chưa đăng tin tuyển dụng nào.
          </div>
          <div v-else class="recent-jobs-list">
            <div v-for="j in company.recent_jobs" :key="j.id" class="recent-job-row">
              <div class="rj-main">
                <router-link :to="`/admin/jobs/${j.id}`" class="rj-title">
                  {{ j.title }}
                </router-link>
                <div class="rj-badges">
                  <StatusBadge :status="j.review_status" domain="review" />
                  <StatusBadge :status="j.publication_status" domain="publication" />
                </div>
                <p v-if="j.publication_status === 'hidden' && j.hidden_reason" class="rj-reason">
                  Lý do ẩn: {{ j.hidden_reason }}
                </p>
              </div>
              <router-link :to="`/admin/jobs/${j.id}`" class="rj-link">Xem →</router-link>
            </div>
          </div>
        </div>
      </div>

      <!-- Cột phải: Form xét duyệt (API-ADM-03) -->
      <div class="side-column">
        <VerificationReview
          :company="company"
          :submitting="submitting"
          @verify="handleVerify"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { adminApi } from '@/services/adminApi';
import StatusBadge from '@/components/common/StatusBadge.vue';
import VerificationReview from '@/components/admin/VerificationReview.vue';

const route = useRoute();
const router = useRouter();
const companyId = route.params.id;

const company = ref(null);
const loading = ref(true);
const submitting = ref(false);
const error = ref('');

const loadCompany = async () => {
  loading.value = true;
  error.value = '';
  try {
    const res = await adminApi.getCompanyDetail(companyId);
    company.value = res.data?.company || res.data;
  } catch (err) {
    error.value = err.message || 'Không thể tải chi tiết doanh nghiệp.';
  } finally {
    loading.value = false;
  }
};

const handleVerify = async (payload) => {
  submitting.value = true;
  try {
    const res = await adminApi.verifyCompany(companyId, payload);
    const restoredCount = res.data?.restored_jobs_count ?? 0;
    if (restoredCount > 0) {
      alert(`Đã phê duyệt xác minh doanh nghiệp và tự động hiển thị lại ${restoredCount} tin tuyển dụng còn hiệu lực.`);
    } else {
      alert('Đã cập nhật trạng thái xác minh doanh nghiệp thành công!');
    }
    await loadCompany();
  } catch (err) {
    alert(err.message || 'Cập nhật xác minh thất bại.');
  } finally {
    submitting.value = false;
  }
};

const formatDate = (ds) => {
  return ds ? new Date(ds).toLocaleString('vi-VN') : '—';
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

const handleViewDoc = async (docId) => {
  try {
    const blob = await adminApi.viewCompanyDocumentBlob(companyId, docId);
    const url = window.URL.createObjectURL(blob);
    window.open(url, '_blank');
    setTimeout(() => window.URL.revokeObjectURL(url), 10000);
  } catch {
    alert('Không thể mở tệp tài liệu.');
  }
};

onMounted(loadCompany);
</script>

<style scoped>
.admin-company-detail-page {
  max-width: 1050px;
}

.page-header {
  margin-bottom: 1.5rem;
}

.back-link {
  color: #0284c7;
  text-decoration: none;
  font-size: 0.8125rem;
  font-weight: 500;
  display: inline-block;
  margin-bottom: 0.25rem;
}

.page-title {
  font-size: 1.5rem;
  font-weight: 800;
  color: #0f172a;
}

.detail-grid {
  display: grid;
  grid-template-columns: 2fr 1fr;
  gap: 1.5rem;
}

.card {
  background-color: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  padding: 1.5rem;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.company-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.25rem;
  padding-bottom: 0.75rem;
  border-bottom: 1px solid #f1f5f9;
}

.company-name {
  font-size: 1.35rem;
  font-weight: 800;
  color: #0f172a;
}

.meta-list {
  list-style: none;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
  margin-bottom: 1.5rem;
}

.meta-list li {
  display: flex;
  font-size: 0.875rem;
}

.meta-label {
  width: 180px;
  color: #64748b;
  flex-shrink: 0;
}

.meta-val {
  font-weight: 600;
  color: #1e293b;
}

.link-site {
  color: #0284c7;
  text-decoration: none;
}

.desc-section {
  border-top: 1px dashed #e2e8f0;
  padding-top: 1rem;
}

.desc-title {
  font-size: 0.875rem;
  font-weight: 700;
  color: #334155;
  margin-bottom: 0.5rem;
}

.desc-content {
  font-size: 0.875rem;
  color: #475569;
  line-height: 1.6;
  white-space: pre-wrap;
}

.state-panel {
  padding: 3rem;
  text-align: center;
  border-radius: 0.5rem;
}

.state-panel.loading {
  color: #0284c7;
  background: #f0f9ff;
}

.state-panel.error {
  color: #b91c1c;
  background: #fef2f2;
}
.stats-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.75rem;
  margin-top: 1rem;
}

.stat-box {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  padding: 0.85rem;
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.stat-box.active {
  border-color: #bbf7d0;
  background: #f0fdf4;
}

.stat-box.danger {
  border-color: #fecaca;
  background: #fef2f2;
}

.stat-num {
  font-size: 1.35rem;
  font-weight: 800;
  color: #0f172a;
}

.stat-label {
  font-size: 0.75rem;
  color: #64748b;
}

.recent-jobs-card {
  margin-top: 1rem;
}

.empty-jobs {
  font-size: 0.875rem;
  color: #94a3b8;
  padding: 0.75rem 0;
}

.recent-jobs-list {
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
  margin-top: 0.65rem;
}

.recent-job-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.75rem;
  padding: 0.65rem 0.85rem;
  border: 1px solid #e2e8f0;
  border-radius: 0.375rem;
  background: #f8fafc;
}

.rj-main {
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
}

.rj-title {
  font-weight: 600;
  color: #0f172a;
  text-decoration: none;
  font-size: 0.9rem;
}

.rj-title:hover {
  color: #0284c7;
}

.rj-badges {
  display: flex;
  gap: 0.4rem;
}

.rj-reason {
  margin: 0;
  font-size: 0.78rem;
  color: #b91c1c;
}

.rj-link {
  font-size: 0.8rem;
  font-weight: 600;
  color: #0284c7;
  text-decoration: none;
  white-space: nowrap;
}

.docs-card {
  margin-top: 1rem;
}

.docs-list {
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
  margin-top: 0.5rem;
}

.doc-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.75rem;
  padding: 0.6rem 0.8rem;
  border: 1px solid #e2e8f0;
  border-radius: 0.375rem;
  font-size: 0.85rem;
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
  font-size: 0.72rem;
  font-weight: 700;
  padding: 0.15rem 0.5rem;
  border-radius: 0.25rem;
}

.btn-view-doc {
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
  padding: 0.35rem 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.8rem;
  font-weight: 600;
  cursor: pointer;
}

.history-list {
  list-style: none;
  padding: 0;
  margin: 0.5rem 0 0;
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
}

.history-item {
  padding: 0.6rem 0.8rem;
  border-left: 3px solid #0284c7;
  background: #f8fafc;
  border-radius: 0.25rem;
  font-size: 0.82rem;
}

.history-top {
  display: flex;
  justify-content: space-between;
}

.history-sub,
.history-note {
  margin: 0.2rem 0 0;
  color: #475569;
}
</style>
