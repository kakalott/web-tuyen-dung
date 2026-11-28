<template>
  <div class="cvs-page">
    <div class="page-header">
      <h1 class="page-title">Quản lý CV</h1>
      <p class="page-subtitle">
        Quản lý các bản CV đã trích xuất thành công và theo dõi lịch sử nộp CV ứng tuyển.
      </p>
    </div>

    <ErrorBanner v-if="error" :message="error" />

    <div v-if="loading" class="state-panel loading">
      Đang tải dữ liệu quản lý CV...
    </div>

    <template v-else>
      <!-- TẦNG 1 (PHÍA TRÊN): KHU VỰC "CV CỦA TÔI" -->
      <section class="tier-section">
        <div class="section-header">
          <div>
            <h2 class="section-title">CV của tôi</h2>
            <p class="section-desc">Chỉ hiển thị các bản CV PDF đã trích xuất thành công.</p>
          </div>
          <button
            type="button"
            @click="showUploadModal = true"
            class="btn-primary"
          >
            + Tải lên CV mới
          </button>
        </div>

        <EmptyState
          v-if="processedCvs.length === 0"
          text="Bạn chưa có CV nào được trích xuất thành công. Hãy tải lên CV PDF để bắt đầu."
        />

        <div v-else class="cv-list">
          <div
            v-for="(cv, idx) in processedCvs"
            :key="cv.id"
            :class="['cv-card', { 'cv-card-latest': idx === 0 }]"
          >
            <div class="cv-card-top">
              <div class="cv-title-wrap">
                <div class="cv-name-row">
                  <strong class="cv-filename">{{ cv.original_filename }}</strong>
                  <span v-if="idx === 0" class="latest-pill">Mới nhất</span>
                  <StatusBadge
                    :status="cv.review_status === 'confirmed' ? 'confirmed' : 'draft'"
                    domain="review"
                  />
                </div>
                <span class="cv-date">Tải lên lúc: {{ formatDate(cv.uploaded_at) }}</span>
              </div>
            </div>

            <!-- Danh sách kỹ năng -->
            <div class="cv-skills-row">
              <div v-if="cv.skills && cv.skills.length" class="skills-wrap">
                <span
                  v-for="(skill, sIdx) in cv.skills"
                  :key="skill.id || skill.name || sIdx"
                  class="skill-chip"
                >
                  {{ skill.name || skill }}
                </span>
              </div>
              <p v-else class="skills-empty">
                Chưa có kỹ năng nào. Bấm "Xem / Sửa kỹ năng" để bổ sung.
              </p>
            </div>

            <!-- Nhóm 4 thao tác trên từng CV -->
            <div class="cv-actions">
              <button
                type="button"
                @click="handleViewPdf(cv.id)"
                class="btn-outline"
              >
                Xem PDF
              </button>
              <router-link
                :to="`/candidate/cvs/${cv.id}/extraction`"
                class="btn-soft-primary"
              >
                Xem / Sửa kỹ năng
              </router-link>
              <button
                type="button"
                @click="showUploadModal = true"
                class="btn-outline"
              >
                Tải mới
              </button>
              <button
                type="button"
                @click="promptDelete(cv)"
                class="btn-danger-outline"
              >
                Xóa
              </button>
            </div>
          </div>
        </div>
      </section>

      <!-- TẦNG 2 (PHÍA DƯỚI): KHU VỰC "LỊCH SỬ NỘP CV & PHỎNG VẤN" -->
      <section class="tier-section">
        <div class="section-header">
          <div>
            <h2 class="section-title">Lịch sử nộp CV &amp; Phỏng vấn</h2>
            <p class="section-desc">Theo dõi các lần ứng tuyển và mở lại đúng bản CV đã nộp.</p>
          </div>
          <router-link to="/candidate/applications" class="view-all-link">
            Xem chi tiết tất cả đơn →
          </router-link>
        </div>

        <EmptyState
          v-if="applications.length === 0"
          text="Bạn chưa nộp CV vào vị trí tuyển dụng nào."
        />

        <div v-else class="app-list">
          <div
            v-for="app in applications"
            :key="app.id"
            :class="['app-card', { 'app-card-interview': app.status === 'interview' }]"
          >
            <div class="app-main">
              <div class="app-top-row">
                <router-link :to="`/jobs/${app.job_id}`" class="job-link">
                  {{ app.job_title }}
                </router-link>
                <div class="app-badges">
                  <StatusBadge :status="app.status" domain="application" />
                </div>
              </div>

              <p class="company-name">{{ app.company_name }}</p>

              <div class="app-meta">
                <span>
                  CV đã nộp:
                  <button
                    v-if="app.cv_id"
                    type="button"
                    @click="handleViewPdf(app.cv_id)"
                    class="cv-link-btn"
                  >
                    📄 {{ app.cv_filename || `CV #${app.cv_id}` }}
                  </button>
                  <span v-else class="text-muted">Không rõ file CV</span>
                </span>
                <span>• Nộp lúc: {{ formatDate(app.applied_at) }}</span>
              </div>

              <!-- Lịch phỏng vấn gần nhất nếu có -->
              <div v-if="app.interviews && app.interviews.length" class="interview-highlight">
                <span class="interview-label">📅 Lịch phỏng vấn gần nhất:</span>
                <span>{{ formatDate(app.interviews[0].scheduled_at) }}</span>
                <span v-if="app.interviews[0].location_or_mode">
                  — {{ app.interviews[0].location_or_mode }}
                </span>
                <StatusBadge :status="app.interviews[0].status" domain="interview" />
              </div>
            </div>

            <div class="app-side">
              <router-link to="/candidate/applications" class="btn-outline-sm">
                Chi tiết đơn
              </router-link>
            </div>
          </div>
        </div>
      </section>
    </template>

    <!-- Modal Upload CV PDF -->
    <div
      v-if="showUploadModal"
      class="modal-overlay"
      @click.self="showUploadModal = false"
    >
      <div class="modal-card">
        <div class="modal-header">
          <h3 class="modal-title">Tải lên CV PDF mới</h3>
          <button
            type="button"
            @click="showUploadModal = false"
            class="modal-close"
            aria-label="Đóng"
          >
            &times;
          </button>
        </div>

        <CVUploadForm @uploaded="handleUploadSuccess" />
      </div>
    </div>

    <!-- ConfirmModal Xóa CV -->
    <ConfirmModal
      :show="showDeleteModal"
      title="Xác nhận xóa CV"
      :message="`Bạn có chắc chắn muốn xóa CV &quot;${deleteTarget?.original_filename || ''}&quot;? Các đơn ứng tuyển đã nộp bằng CV này vẫn được giữ nguyên lịch sử.`"
      confirm-text="Xóa CV"
      :destructive="true"
      :loading="deleting"
      @confirm="confirmDelete"
      @cancel="cancelDelete"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { cvApi } from '@/services/cvApi';
import { applicationApi } from '@/services/applicationApi';
import CVUploadForm from '@/components/candidate/CVUploadForm.vue';
import ErrorBanner from '@/components/common/ErrorBanner.vue';
import EmptyState from '@/components/common/EmptyState.vue';
import StatusBadge from '@/components/common/StatusBadge.vue';
import ConfirmModal from '@/components/common/ConfirmModal.vue';

const router = useRouter();
const cvs = ref([]);
const applications = ref([]);
const loading = ref(true);
const error = ref('');
const showUploadModal = ref(false);

const showDeleteModal = ref(false);
const deleteTarget = ref(null);
const deleting = ref(false);

// Chỉ hiển thị các CV đã trích xuất thành công
const processedCvs = computed(() =>
  cvs.value.filter((cv) => cv.parse_status === 'processed')
);

const loadData = async () => {
  loading.value = true;
  error.value = '';
  try {
    const [cvRes, appRes] = await Promise.all([
      cvApi.getCvs(),
      applicationApi.getCandidateApplications({ page_size: 20 }),
    ]);

    const rawCvs = cvRes?.data?.items ?? cvRes?.data?.data ?? cvRes?.data ?? [];
    cvs.value = Array.isArray(rawCvs) ? rawCvs : [];

    const rawApps = appRes?.data?.items ?? appRes?.data?.data ?? appRes?.data ?? [];
    applications.value = Array.isArray(rawApps) ? rawApps : [];
  } catch (err) {
    error.value = err.message || 'Không thể tải dữ liệu quản lý CV.';
  } finally {
    loading.value = false;
  }
};

const handleViewPdf = async (cvId) => {
  try {
    const blob = await cvApi.viewOwnBlob(cvId);
    const url = window.URL.createObjectURL(blob);
    window.open(url, '_blank');
    setTimeout(() => window.URL.revokeObjectURL(url), 10000);
  } catch {
    error.value = 'Không thể mở tệp PDF. Vui lòng thử lại.';
  }
};

const handleUploadSuccess = async (uploadedCv) => {
  showUploadModal.value = false;
  if (uploadedCv?.id && uploadedCv?.parse_status === 'processed') {
    router.push(`/candidate/cvs/${uploadedCv.id}/extraction`);
  } else {
    await loadData();
  }
};

const promptDelete = (cv) => {
  deleteTarget.value = cv;
  showDeleteModal.value = true;
};

const cancelDelete = () => {
  if (deleting.value) return;
  showDeleteModal.value = false;
  deleteTarget.value = null;
};

const confirmDelete = async () => {
  if (!deleteTarget.value) return;
  deleting.value = true;
  try {
    await cvApi.deleteCv(deleteTarget.value.id);
    cvs.value = cvs.value.filter((item) => item.id !== deleteTarget.value.id);
    showDeleteModal.value = false;
    deleteTarget.value = null;
  } catch (err) {
    error.value = err.message || 'Không thể xóa CV. Vui lòng thử lại.';
  } finally {
    deleting.value = false;
  }
};

const formatDate = (iso) => (iso ? new Date(iso).toLocaleString('vi-VN') : '—');

onMounted(loadData);
</script>

<style scoped>
.cvs-page {
  max-width: 850px;
}

.page-header {
  margin-bottom: 1.5rem;
}

.page-title {
  font-size: 1.5rem;
  font-weight: 700;
  color: #0f172a;
  margin: 0 0 0.35rem;
}

.page-subtitle {
  margin: 0;
  font-size: 0.875rem;
  color: #64748b;
}

.state-panel {
  padding: 2rem;
  text-align: center;
  border-radius: 0.5rem;
  font-size: 0.875rem;
}

.state-panel.loading {
  color: #2563eb;
  background: #eff6ff;
}

.tier-section {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.75rem;
  padding: 1.5rem;
  margin-bottom: 1.75rem;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
}

.section-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding-bottom: 1rem;
  margin-bottom: 1rem;
  border-bottom: 1px solid #e2e8f0;
}

.section-title {
  margin: 0;
  font-size: 1.15rem;
  font-weight: 700;
  color: #0f172a;
}

.section-desc {
  margin: 0.2rem 0 0;
  font-size: 0.8125rem;
  color: #64748b;
}

.btn-primary {
  background: #2563eb;
  color: #ffffff;
  border: none;
  padding: 0.55rem 1.1rem;
  border-radius: 0.5rem;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s;
}

.btn-primary:hover {
  background: #1d4ed8;
}

.cv-list,
.app-list {
  display: flex;
  flex-direction: column;
  gap: 0.9rem;
}

.cv-card {
  border: 1px solid #e2e8f0;
  border-radius: 0.625rem;
  padding: 1.15rem 1.25rem;
  background: #ffffff;
  display: flex;
  flex-direction: column;
  gap: 0.85rem;
}

.cv-card-latest {
  border: 1.5px solid #93c5fd;
  background: #f8fbff;
}

.cv-card-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 0.75rem;
}

.cv-title-wrap {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.cv-name-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.cv-filename {
  font-size: 1.05rem;
  font-weight: 700;
  color: #0f172a;
  word-break: break-word;
}

.latest-pill {
  padding: 0.15rem 0.55rem;
  border-radius: 9999px;
  font-size: 0.72rem;
  font-weight: 700;
  background: #2563eb;
  color: #ffffff;
}

.cv-date {
  font-size: 0.8125rem;
  color: #64748b;
}

.skills-wrap {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}

.skill-chip {
  padding: 0.22rem 0.65rem;
  font-size: 0.8125rem;
  font-weight: 500;
  border-radius: 9999px;
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
}

.skills-empty {
  margin: 0;
  font-size: 0.8125rem;
  color: #94a3b8;
  font-style: italic;
}

.cv-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.55rem;
  padding-top: 0.25rem;
}

.btn-soft-primary {
  display: inline-block;
  padding: 0.42rem 0.85rem;
  border-radius: 0.375rem;
  background: #eff6ff;
  color: #1d4ed8;
  font-size: 0.8125rem;
  font-weight: 600;
  text-decoration: none;
  border: 1px solid #bfdbfe;
}

.btn-soft-primary:hover {
  background: #dbeafe;
}

.btn-outline {
  background: #ffffff;
  color: #334155;
  border: 1px solid #cbd5e1;
  padding: 0.42rem 0.85rem;
  border-radius: 0.375rem;
  font-size: 0.8125rem;
  font-weight: 500;
  cursor: pointer;
}

.btn-outline:hover {
  background: #f8fafc;
}

.btn-danger-outline {
  background: #ffffff;
  color: #dc2626;
  border: 1px solid #fecaca;
  padding: 0.42rem 0.85rem;
  border-radius: 0.375rem;
  font-size: 0.8125rem;
  font-weight: 500;
  cursor: pointer;
}

.btn-danger-outline:hover {
  background: #fef2f2;
}

.view-all-link {
  font-size: 0.875rem;
  font-weight: 600;
  color: #2563eb;
  text-decoration: none;
}

.view-all-link:hover {
  text-decoration: underline;
}

.app-card {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  border: 1px solid #e2e8f0;
  border-radius: 0.625rem;
  padding: 1rem 1.15rem;
  background: #ffffff;
}

.app-card-interview {
  border-left: 4px solid #f59e0b;
  background: #fffbeb;
}

.app-main {
  flex: 1;
  min-width: 240px;
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
}

.app-top-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.6rem;
}

.job-link {
  font-size: 1rem;
  font-weight: 700;
  color: #0f172a;
  text-decoration: none;
}

.job-link:hover {
  color: #2563eb;
}

.company-name {
  margin: 0;
  font-size: 0.875rem;
  color: #475569;
  font-weight: 500;
}

.app-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.65rem;
  font-size: 0.8125rem;
  color: #64748b;
}

.cv-link-btn {
  background: none;
  border: none;
  padding: 0;
  color: #2563eb;
  font-size: 0.8125rem;
  font-weight: 600;
  cursor: pointer;
  text-decoration: underline;
}

.cv-link-btn:hover {
  color: #1d4ed8;
}

.interview-highlight {
  margin-top: 0.35rem;
  padding: 0.45rem 0.65rem;
  background: #ffffff;
  border: 1px solid #fde68a;
  border-radius: 0.375rem;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.45rem;
  font-size: 0.8125rem;
  color: #334155;
}

.interview-label {
  font-weight: 600;
  color: #92400e;
}

.app-side {
  flex-shrink: 0;
}

.btn-outline-sm {
  display: inline-block;
  padding: 0.35rem 0.75rem;
  border-radius: 0.375rem;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  font-size: 0.8125rem;
  font-weight: 500;
  text-decoration: none;
}

.btn-outline-sm:hover {
  background: #f8fafc;
}

.text-muted {
  color: #94a3b8;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 50;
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
}

.modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 1rem;
}

.modal-title {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 700;
  color: #0f172a;
}

.modal-close {
  background: none;
  border: none;
  font-size: 1.5rem;
  line-height: 1;
  color: #94a3b8;
  cursor: pointer;
  padding: 0;
}

.modal-close:hover {
  color: #475569;
}
</style>
