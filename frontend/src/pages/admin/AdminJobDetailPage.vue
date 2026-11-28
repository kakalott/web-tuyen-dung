<template>
  <div class="admin-job-detail-page">
    <div class="page-header">
      <router-link to="/admin/jobs" class="back-link">← Quay lại danh sách tin chờ duyệt</router-link>
      <h1 class="page-title">Kiểm duyệt Nội dung Tin tuyển dụng</h1>
    </div>

    <div v-if="loading" class="state-panel loading">Đang tải chi tiết tin tuyển dụng...</div>
    <div v-else-if="error" class="state-panel error">{{ error }}</div>

    <div v-else-if="job" class="detail-grid">
      <!-- Cột trái: Nội dung tin tuyển dụng -->
      <div class="main-column">
        <div class="card">
          <div class="job-header">
            <h2 class="job-title">{{ job.title }}</h2>
            <div class="badges-row">
              <StatusBadge :status="job.review_status" domain="review" />
              <StatusBadge :status="job.publication_status" domain="publication" />
            </div>
          </div>

          <p class="company-sub">
            Doanh nghiệp: <strong>{{ job.company?.company_name || job.company_name || '—' }}</strong>
            <span class="created-at">(Đăng ngày: {{ formatDate(job.created_at) }})</span>
          </p>

          <hr class="divider" />

          <div class="content-block">
            <h4 class="block-title">Mô tả công việc:</h4>
            <p class="pre-text">{{ job.description }}</p>
          </div>

          <div class="content-block">
            <h4 class="block-title">Yêu cầu ứng viên:</h4>
            <p class="pre-text">{{ job.requirements_text }}</p>
          </div>

          <!-- Kỹ năng -->
          <div class="content-block">
            <h4 class="block-title">Kỹ năng gắn với tin:</h4>
            <div class="skills-wrap">
              <span v-for="s in job.skills" :key="s.id" :class="['skill-pill', s.requirement_type || s.pivot?.requirement_type]">
                {{ s.name }} ({{ (s.requirement_type || s.pivot?.requirement_type) === 'required' ? 'Bắt buộc' : 'Ưu tiên' }})
              </span>
              <span v-if="!job.skills?.length" class="text-muted text-sm">Không gắn kỹ năng nào.</span>
            </div>
          </div>
        </div>

        <!-- Bảng so sánh Bản đang công khai vs Bản đề xuất chỉnh sửa -->
        <div v-if="job.has_pending_revision && job.pending_revision" class="card revision-diff-card">
          <div class="diff-header">
            <h3 class="diff-title">So sánh bản chỉnh sửa chờ duyệt</h3>
            <span class="diff-time">Gửi lúc: {{ formatDate(job.pending_revision_submitted_at) }}</span>
          </div>
          <p class="diff-subtitle">
            Bản tin cũ vẫn đang hiển thị công khai. Dưới đây là các thay đổi doanh nghiệp đề xuất:
          </p>

          <div class="diff-table">
            <div class="diff-row">
              <div class="diff-field">Tiêu đề</div>
              <div class="diff-old">{{ job.title }}</div>
              <div :class="['diff-new', { changed: job.title !== job.pending_revision.title }]">
                {{ job.pending_revision.title }}
              </div>
            </div>

            <div class="diff-row">
              <div class="diff-field">Mô tả công việc</div>
              <div class="diff-old pre-text">{{ job.description }}</div>
              <div :class="['diff-new pre-text', { changed: job.description !== job.pending_revision.description }]">
                {{ job.pending_revision.description }}
              </div>
            </div>

            <div class="diff-row">
              <div class="diff-field">Yêu cầu ứng viên</div>
              <div class="diff-old pre-text">{{ job.requirements_text }}</div>
              <div :class="['diff-new pre-text', { changed: job.requirements_text !== job.pending_revision.requirements_text }]">
                {{ job.pending_revision.requirements_text }}
              </div>
            </div>

            <div class="diff-row">
              <div class="diff-field">Danh mục &amp; Hạn nộp</div>
              <div class="diff-old">
                {{ job.job_group?.name || '—' }} • {{ job.employment_type?.name || '—' }} •
                {{ job.work_mode?.name || '—' }} • {{ job.seniority_level?.name || '—' }} •
                Hạn: {{ formatDate(job.expires_at) }}
              </div>
              <div class="diff-new changed">
                {{ job.pending_revision.job_group?.name || '—' }} •
                {{ job.pending_revision.employment_type?.name || '—' }} •
                {{ job.pending_revision.work_mode?.name || '—' }} •
                {{ job.pending_revision.seniority_level?.name || '—' }} •
                Hạn: {{ formatDate(job.pending_revision.expires_at) }}
              </div>
            </div>

            <div class="diff-row">
              <div class="diff-field">Kỹ năng đề xuất</div>
              <div class="diff-old">
                <span v-for="s in job.skills" :key="`old-${s.id}`" :class="['skill-pill', s.requirement_type || s.pivot?.requirement_type]">
                  {{ s.name }}
                </span>
              </div>
              <div class="diff-new changed">
                <span v-for="s in job.pending_revision.skills" :key="`new-${s.id}`" :class="['skill-pill', s.requirement_type]">
                  {{ s.name }} ({{ s.requirement_type === 'required' ? 'Bắt buộc' : 'Ưu tiên' }})
                </span>
                <span v-if="!job.pending_revision.skills?.length" class="text-muted text-sm">Không có</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Cột phải: Thao tác phê duyệt / từ chối / ẩn / gỡ ẩn theo 2 trục trạng thái -->
      <div class="side-column">
        <div class="card actions-card">
          <h3 class="side-title">Hành động quản trị</h3>
          <p class="side-desc">Các thao tác được hiển thị đúng theo trạng thái duyệt và trạng thái hiển thị của tin.</p>

          <div v-if="actionMessage" class="action-success-banner">{{ actionMessage }}</div>

          <!-- Trục 1: Kiểm duyệt nội dung (chỉ hiện khi pending hoặc có bản sửa chờ duyệt) -->
          <template v-if="canReview">
            <button
              @click="handleApprove"
              :disabled="submitting || !isCompanyVerified || isExpired"
              class="btn-action approve"
            >
              {{ job.has_pending_revision ? 'Duyệt bản chỉnh sửa' : 'Phê duyệt tin' }}
            </button>

            <button
              @click="promptAction('request_changes')"
              :disabled="submitting"
              class="btn-action request-changes"
            >
              Yêu cầu cải thiện
            </button>

            <button
              @click="promptAction('reject')"
              :disabled="submitting"
              class="btn-action reject"
            >
              {{ job.has_pending_revision ? '✕ Từ chối bản chỉnh sửa' : 'Từ chối' }}
            </button>

            <p v-if="!isCompanyVerified" class="unhide-blocker">
              Không thể phê duyệt tin này vì doanh nghiệp sở hữu chưa được xác minh.
              <router-link :to="`/admin/companies/${job.company_id}`" class="blocker-link">
                Xác minh doanh nghiệp trước →
              </router-link>
            </p>
            <p v-else-if="isExpired" class="unhide-blocker">
              Tin tuyển dụng đã quá hạn nộp hồ sơ nên không thể phê duyệt. Vui lòng yêu cầu doanh nghiệp cập nhật lại hạn nộp.
            </p>
          </template>

          <!-- Trục 2: Ẩn tin (chỉ hiện khi approved + active) -->
          <button
            v-if="canHide"
            @click="promptAction('hide')"
            :disabled="submitting"
            class="btn-action hide"
          >
            Ẩn tin (Vi phạm chính sách)
          </button>

          <!-- Trục 2: Gỡ ẩn / Mở hiển thị lại (chỉ hiện khi approved + hidden) -->
          <div v-if="isHiddenApproved" class="unhide-panel">
            <div class="hidden-reason-box">
              <strong>Lý do đang bị ẩn:</strong>
              <p>{{ job.hidden_reason || 'Không có lý do chi tiết.' }}</p>
            </div>

            <button
              type="button"
              @click="promptAction('unhide')"
              :disabled="submitting || !canUnhide"
              class="btn-action unhide"
            >
              Mở hiển thị lại
            </button>

            <button
              type="button"
              @click="promptAction('request_changes')"
              :disabled="submitting"
              class="btn-action request-changes"
            >
              Yêu cầu cải thiện
            </button>

            <button
              type="button"
              @click="promptAction('reject')"
              :disabled="submitting"
              class="btn-action reject"
            >
              ✕ Từ chối tin (Chuyển về bị từ chối)
            </button>

            <p v-if="!isCompanyVerified" class="unhide-blocker">
              Không thể mở hiển thị lại tin này vì doanh nghiệp đang ở trạng thái chưa xác minh.
              <router-link :to="`/admin/companies/${job.company_id}`" class="blocker-link">
                Xác minh doanh nghiệp trước →
              </router-link>
            </p>
            <p v-else-if="isExpired" class="unhide-blocker">
              Tin tuyển dụng đã quá hạn nộp hồ sơ nên không thể mở hiển thị lại.
            </p>
          </div>

          <div v-if="!canReview && !canHide && !isHiddenApproved && job.review_status === 'rejected'" class="rejected-status-box">
            <strong>Tin đang ở trạng thái Từ chối</strong>
            <p class="rejected-sub">Chờ doanh nghiệp chỉnh sửa và gửi duyệt lại.</p>
            <p v-if="job.rejection_reason" class="rejected-reason">
              <strong>Lý do từ chối:</strong> {{ job.rejection_reason }}
            </p>
          </div>
          <p v-else-if="!canReview && !canHide && !isHiddenApproved" class="no-actions-hint">
            Tin hiện ở trạng thái {{ job.review_status }} / {{ job.publication_status }}. Không có hành động khả dụng.
          </p>
        </div>
      </div>
    </div>

    <!-- Confirm Modal Nhập Lý do / Ghi chú -->
    <div v-if="modalOpen" class="modal-overlay" @click.self="modalOpen = false">
      <div class="modal-card">
        <h3 class="modal-title">
          {{
            modalType === 'reject'
              ? 'Lý do từ chối phê duyệt tin'
              : modalType === 'request_changes'
                ? 'Yêu cầu cải thiện nội dung tin'
                : modalType === 'hide'
                  ? 'Lý do ẩn tin tuyển dụng vi phạm'
                  : 'Mở hiển thị lại tin tuyển dụng'
          }}
        </h3>
        <p class="modal-subtitle">
          {{
            modalType === 'unhide'
              ? 'Tin tuyển dụng sẽ quay về trạng thái Đang hoạt động và thông báo cho doanh nghiệp.'
              : 'Lý do này sẽ được gửi thông báo trực tiếp tới doanh nghiệp qua hệ thống (API-NOTI-01).'
          }}
        </p>

        <textarea
          v-model="reasonText"
          rows="4"
          class="modal-textarea"
          :placeholder="modalType === 'unhide' ? 'Ghi chú cho doanh nghiệp (tùy chọn)...' : 'Bắt buộc nhập lý do chi tiết...'"
          :required="modalType !== 'unhide'"
        ></textarea>

        <div v-if="modalError" class="modal-error">{{ modalError }}</div>

        <div class="modal-actions">
          <button type="button" @click="modalOpen = false" class="btn-cancel">Hủy</button>
          <button
            type="button"
            @click="submitAction"
            :disabled="submitting || (modalType !== 'unhide' && !reasonText.trim())"
            :class="['btn-confirm', modalType]"
          >
            {{ submitting ? 'Đang gửi...' : modalType === 'unhide' ? 'Xác nhận mở hiển thị lại' : 'Xác nhận xử lý' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { adminApi } from '@/services/adminApi';
import StatusBadge from '@/components/common/StatusBadge.vue';

const route = useRoute();
const router = useRouter();
const jobId = route.params.id;

const job = ref(null);
const loading = ref(true);
const submitting = ref(false);
const error = ref('');
const actionMessage = ref('');

const canReview = computed(
  () => job.value?.review_status === 'pending' || Boolean(job.value?.has_pending_revision)
);
const canHide = computed(
  () => job.value?.review_status === 'approved' && job.value?.publication_status === 'active'
);
const isHiddenApproved = computed(
  () => job.value?.review_status === 'approved' && job.value?.publication_status === 'hidden'
);
const isCompanyVerified = computed(
  () => job.value?.company?.verification_status === 'verified'
);
const isExpired = computed(() =>
  job.value?.publication_status === 'expired'
  || Boolean(job.value?.expires_at && new Date(job.value.expires_at) <= new Date())
);
const canUnhide = computed(
  () => isHiddenApproved.value && isCompanyVerified.value && !isExpired.value
);

const modalOpen = ref(false);
const modalType = ref('');
const reasonText = ref('');
const modalError = ref('');

const loadJob = async () => {
  loading.value = true;
  error.value = '';
  try {
    const res = await adminApi.getJobDetail(jobId);
    const payload = res?.data?.job ?? res?.data?.data ?? res?.data ?? null;
    job.value = payload;
  } catch (err) {
    error.value = err.message || 'Không thể tải chi tiết tin tuyển dụng.';
  } finally {
    loading.value = false;
  }
};

const handleApprove = async () => {
  if (!confirm('Xác nhận phê duyệt tin tuyển dụng này?')) return;
  submitting.value = true;
  try {
    await adminApi.reviewJob(jobId, { decision: 'approve' });
    alert('Đã phê duyệt tin thành công!');
    router.push('/admin/jobs');
  } catch (err) {
    alert(err.message || 'Phê duyệt thất bại.');
  } finally {
    submitting.value = false;
  }
};

const promptAction = (type) => {
  modalType.value = type;
  reasonText.value = '';
  modalError.value = '';
  modalOpen.value = true;
};

const submitAction = async () => {
  if (modalType.value !== 'unhide' && !reasonText.value.trim()) {
    modalError.value = 'Vui lòng nhập lý do cụ thể.';
    return;
  }
  submitting.value = true;
  modalError.value = '';
  try {
    if (modalType.value === 'reject' || modalType.value === 'request_changes') {
      await adminApi.reviewJob(jobId, {
        decision: modalType.value,
        reason: reasonText.value.trim(),
      });
      alert(
        modalType.value === 'request_changes'
          ? 'Đã gửi yêu cầu cải thiện tin tới doanh nghiệp.'
          : 'Đã từ chối tin tuyển dụng.'
      );
      modalOpen.value = false;
      router.push('/admin/jobs');
    } else if (modalType.value === 'hide') {
      await adminApi.hideJob(jobId, {
        reason: reasonText.value.trim(),
      });
      alert('Đã ẩn tin tuyển dụng vi phạm.');
      modalOpen.value = false;
      router.push('/admin/jobs');
    } else if (modalType.value === 'unhide') {
      await adminApi.unhideJob(jobId, {
        note: reasonText.value.trim() || null,
      });
      modalOpen.value = false;
      actionMessage.value = 'Đã mở hiển thị lại tin tuyển dụng thành công!';
      await loadJob();
    }
  } catch (err) {
    modalError.value = err.message || 'Thao tác không thành công.';
  } finally {
    submitting.value = false;
  }
};

const formatDate = (ds) => {
  return ds ? new Date(ds).toLocaleString('vi-VN') : '—';
};

onMounted(loadJob);
</script>

<style scoped>
.admin-job-detail-page {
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

.job-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1rem;
}

.job-title {
  font-size: 1.35rem;
  font-weight: 800;
  color: #0f172a;
}

.badges-row {
  display: flex;
  gap: 0.5rem;
}

.company-sub {
  font-size: 0.875rem;
  color: #475569;
  margin-top: 0.5rem;
}

.created-at {
  font-size: 0.75rem;
  color: #94a3b8;
  margin-left: 0.5rem;
}

.divider {
  border: none;
  border-top: 1px solid #f1f5f9;
  margin: 1.25rem 0;
}

.content-block {
  margin-bottom: 1.25rem;
}

.block-title {
  font-size: 0.9rem;
  font-weight: 700;
  color: #334155;
  margin-bottom: 0.5rem;
}

.pre-text {
  font-size: 0.875rem;
  color: #475569;
  line-height: 1.6;
  white-space: pre-wrap;
}

.skills-wrap {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.skill-pill {
  padding: 0.25rem 0.6rem;
  border-radius: 0.25rem;
  font-size: 0.75rem;
  font-weight: 600;
}

.skill-pill.required {
  background-color: #fee2e2;
  color: #991b1b;
}

.skill-pill.preferred {
  background-color: #e0f2fe;
  color: #0369a1;
}

.side-title {
  font-size: 1rem;
  font-weight: 700;
  color: #1e293b;
  margin-bottom: 0.25rem;
}

.side-desc {
  font-size: 0.8125rem;
  color: #64748b;
  margin-bottom: 1.25rem;
}

.actions-card {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.btn-action {
  padding: 0.75rem;
  border-radius: 0.375rem;
  border: none;
  font-weight: 700;
  font-size: 0.875rem;
  cursor: pointer;
  transition: opacity 0.15s;
}

.btn-action:hover:not(:disabled) {
  opacity: 0.9;
}

.btn-action:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.btn-action.approve {
  background-color: #16a34a;
  color: #ffffff;
}

.btn-action.reject {
  background-color: #ea580c;
  color: #ffffff;
}

.btn-action.hide {
  background-color: #dc2626;
  color: #ffffff;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  background-color: rgba(0, 0, 0, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 50;
}

.modal-card {
  background-color: #ffffff;
  border-radius: 0.5rem;
  padding: 1.5rem;
  max-width: 480px;
  width: 90%;
  box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
}

.modal-title {
  font-size: 1.1rem;
  font-weight: 800;
  color: #0f172a;
  margin-bottom: 0.25rem;
}

.modal-subtitle {
  font-size: 0.8125rem;
  color: #64748b;
  margin-bottom: 1rem;
}

.modal-textarea {
  width: 100%;
  padding: 0.625rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  outline: none;
  box-sizing: border-box;
}

.modal-textarea:focus {
  border-color: #0284c7;
}

.modal-error {
  color: #dc2626;
  font-size: 0.75rem;
  margin-top: 0.5rem;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
  margin-top: 1rem;
}

.btn-cancel {
  background-color: #e2e8f0;
  color: #475569;
  border: none;
  padding: 0.5rem 1rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  cursor: pointer;
}

.btn-confirm {
  color: #ffffff;
  border: none;
  padding: 0.5rem 1.25rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  font-weight: 700;
  cursor: pointer;
}

.btn-confirm.reject {
  background-color: #ea580c;
}

.btn-confirm.hide {
  background-color: #dc2626;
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
.revision-diff-card {
  margin-top: 1.5rem;
  border: 1.5px solid #fde68a;
  background: #fffdf5;
}

.diff-header {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.35rem;
}

.diff-title {
  margin: 0;
  font-size: 1.05rem;
  font-weight: 700;
  color: #92400e;
}

.diff-time {
  font-size: 0.8rem;
  color: #64748b;
}

.diff-subtitle {
  margin: 0 0 1rem;
  font-size: 0.85rem;
  color: #475569;
}

.diff-table {
  display: flex;
  flex-direction: column;
  gap: 0.85rem;
}

.diff-row {
  display: grid;
  grid-template-columns: 140px 1fr 1fr;
  gap: 0.75rem;
  padding: 0.75rem;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.375rem;
  font-size: 0.85rem;
}

.diff-field {
  font-weight: 700;
  color: #1e293b;
}

.diff-old {
  color: #64748b;
  background: #f8fafc;
  padding: 0.5rem;
  border-radius: 0.25rem;
}

.diff-new {
  color: #0f172a;
  background: #f8fafc;
  padding: 0.5rem;
  border-radius: 0.25rem;
}

.diff-new.changed {
  background: #fefce8;
  border: 1px solid #fde047;
}

.action-success-banner {
  background: #dcfce7;
  color: #166534;
  border: 1px solid #bbf7d0;
  padding: 0.6rem 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.82rem;
  margin-bottom: 0.75rem;
}

.unhide-panel {
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
}

.hidden-reason-box {
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #991b1b;
  padding: 0.65rem 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.82rem;
}

.hidden-reason-box p {
  margin: 0.25rem 0 0;
}

.btn-action.unhide {
  background-color: #16a34a;
  color: #ffffff;
}

.btn-action.unhide:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.btn-action.request-changes {
  background-color: #fffbeb;
  color: #b45309;
  border: 1px solid #fcd34d;
}

.btn-confirm.request_changes {
  background-color: #d97706;
}

.btn-confirm.unhide {
  background-color: #16a34a;
}

.unhide-blocker {
  margin: 0;
  font-size: 0.8rem;
  color: #b45309;
  background: #fffbeb;
  border: 1px solid #fde68a;
  padding: 0.55rem 0.7rem;
  border-radius: 0.375rem;
}

.blocker-link {
  display: inline-block;
  margin-top: 0.25rem;
  color: #0284c7;
  font-weight: 600;
  text-decoration: underline;
}

.no-actions-hint {
  margin: 0;
  font-size: 0.82rem;
  color: #64748b;
}

.rejected-status-box {
  background: #fef2f2;
  border: 1px solid #fecaca;
  border-radius: 0.375rem;
  padding: 0.75rem;
  color: #991b1b;
  font-size: 0.85rem;
}

.rejected-sub {
  margin: 0.25rem 0 0;
  font-size: 0.8rem;
}

.rejected-reason {
  margin: 0.45rem 0 0;
  font-size: 0.82rem;
  color: #7f1d1d;
}
</style>
