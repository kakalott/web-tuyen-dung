<template>
  <section class="history-section">
    <!-- Thanh chuyển Tab -->
    <div class="tab-bar">
      <button
        type="button"
        @click="activeTab = 'submissions'"
        :class="['tab-btn', { active: activeTab === 'submissions' }]"
      >
        Lịch sử nộp CV ({{ applications.length }})
      </button>
      <button
        type="button"
        @click="activeTab = 'versions'"
        :class="['tab-btn', { active: activeTab === 'versions' }]"
      >
        Các bản CV trước đó ({{ olderCvs.length }})
      </button>
    </div>

    <!-- Tab 1: Lịch sử nộp CV vào các tin tuyển dụng -->
    <div v-if="activeTab === 'submissions'" class="tab-content">
      <div v-if="applications.length === 0" class="empty-state">
        Bạn chưa nộp CV vào vị trí tuyển dụng nào.
      </div>

      <div v-else class="item-list">
        <div v-for="app in applications" :key="app.id" class="list-row">
          <div class="row-main">
            <router-link :to="`/jobs/${app.job_id}`" class="job-link">
              {{ app.job_title }}
            </router-link>
            <p class="company-name">{{ app.company_name }}</p>
            <div class="row-meta">
              <span>
                CV đã nộp:
                <button
                  v-if="app.cv_id"
                  type="button"
                  @click="$emit('view-pdf', app.cv_id)"
                  class="cv-link-btn"
                >
                  📄 {{ app.cv_filename || `CV #${app.cv_id}` }}
                </button>
              </span>
              <span>• Nộp lúc: {{ formatDate(app.applied_at) }}</span>
            </div>
          </div>

          <div class="row-actions">
            <StatusBadge :status="app.status" domain="application" />
            <router-link to="/candidate/applications" class="detail-link">
              Chi tiết đơn
            </router-link>
          </div>
        </div>
      </div>
    </div>

    <!-- Tab 2: Danh sách các phiên bản CV cũ đã tải lên -->
    <div v-else class="tab-content">
      <div v-if="olderCvs.length === 0" class="empty-state">
        Chưa có phiên bản CV cũ nào khác.
      </div>

      <div v-else class="item-list">
        <div v-for="item in olderCvs" :key="item.id" class="list-row">
          <div class="row-main">
            <div class="version-title">
              <span class="version-name">{{ item.original_filename }}</span>
              <StatusBadge :status="item.parse_status" domain="cv" />
            </div>
            <p class="version-date">Tải lên lúc: {{ formatDate(item.uploaded_at) }}</p>
          </div>

          <div class="row-actions">
            <router-link
              :to="`/candidate/cvs/${item.id}/extraction`"
              class="btn-sm-soft"
            >
              Kỹ năng
            </router-link>
            <button
              type="button"
              @click="$emit('view-pdf', item.id)"
              class="btn-sm-outline"
            >
              Xem PDF
            </button>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup>
import { ref } from 'vue';
import StatusBadge from '@/components/common/StatusBadge.vue';

defineProps({
  applications: { type: Array, default: () => [] },
  olderCvs: { type: Array, default: () => [] },
});

defineEmits(['view-pdf']);

const activeTab = ref('submissions');

const formatDate = (iso) => (iso ? new Date(iso).toLocaleString('vi-VN') : '—');
</script>

<style scoped>
.history-section {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.75rem;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
  overflow: hidden;
}

.tab-bar {
  display: flex;
  flex-wrap: wrap;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
}

.tab-btn {
  padding: 0.85rem 1.25rem;
  font-size: 0.875rem;
  font-weight: 600;
  color: #64748b;
  background: transparent;
  border: none;
  border-bottom: 2px solid transparent;
  cursor: pointer;
  transition: color 0.15s, background-color 0.15s;
}

.tab-btn:hover {
  color: #1e293b;
}

.tab-btn.active {
  background: #ffffff;
  color: #2563eb;
  border-bottom-color: #2563eb;
}

.tab-content {
  padding: 1.25rem;
}

.empty-state {
  padding: 2rem 1rem;
  text-align: center;
  font-size: 0.875rem;
  color: #94a3b8;
}

.item-list {
  display: flex;
  flex-direction: column;
}

.list-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.9rem 0;
  border-bottom: 1px solid #f1f5f9;
}

.list-row:last-child {
  border-bottom: none;
}

.row-main {
  flex: 1;
  min-width: 220px;
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.job-link {
  font-size: 1rem;
  font-weight: 600;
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
}

.row-meta {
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

.row-actions {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  flex-shrink: 0;
}

.detail-link {
  font-size: 0.8125rem;
  color: #475569;
  text-decoration: underline;
}

.detail-link:hover {
  color: #2563eb;
}

.version-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.version-name {
  font-weight: 600;
  color: #1e293b;
  font-size: 0.9375rem;
}

.version-date {
  margin: 0;
  font-size: 0.8125rem;
  color: #94a3b8;
}

.btn-sm-soft {
  padding: 0.35rem 0.75rem;
  font-size: 0.8125rem;
  font-weight: 500;
  border-radius: 0.375rem;
  border: 1px solid #bfdbfe;
  background: #eff6ff;
  color: #1d4ed8;
  text-decoration: none;
}

.btn-sm-soft:hover {
  background: #dbeafe;
}

.btn-sm-outline {
  padding: 0.35rem 0.75rem;
  font-size: 0.8125rem;
  font-weight: 500;
  border-radius: 0.375rem;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #334155;
  cursor: pointer;
}

.btn-sm-outline:hover {
  background: #f8fafc;
}
</style>
