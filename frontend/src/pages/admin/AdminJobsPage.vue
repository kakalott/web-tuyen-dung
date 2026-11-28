<template>
  <div class="admin-jobs-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">Kiểm duyệt &amp; Quản lý Tin tuyển dụng</h1>
        <p class="page-subtitle">Theo dõi tin chờ duyệt, tin đang bị ẩn, tin đang hoạt động và tin bị từ chối</p>
      </div>
      <button @click="loadJobs" class="btn-refresh">Làm mới</button>
    </div>

    <!-- Thanh Tab lọc trạng thái -->
    <div class="tabs-bar">
      <button
        type="button"
        @click="switchTab('pending')"
        :class="['tab-btn', { active: activeTab === 'pending' }]"
      >
        Chờ duyệt ({{ summary.pending_total }})
      </button>
      <button
        type="button"
        @click="switchTab('hidden')"
        :class="['tab-btn', { active: activeTab === 'hidden' }]"
      >
        Đang bị ẩn ({{ summary.hidden_total }})
      </button>
      <button
        type="button"
        @click="switchTab('active')"
        :class="['tab-btn', { active: activeTab === 'active' }]"
      >
        Đang hoạt động ({{ summary.active_total }})
      </button>
      <button
        type="button"
        @click="switchTab('rejected')"
        :class="['tab-btn', { active: activeTab === 'rejected' }]"
      >
        Đã từ chối ({{ summary.rejected_total }})
      </button>
      <button
        type="button"
        @click="switchTab('expired')"
        :class="['tab-btn', { active: activeTab === 'expired' }]"
      >
        Đã hết hạn ({{ summary.expired_total }})
      </button>
    </div>

    <!-- Thanh tìm kiếm -->
    <div class="toolbar-card">
      <input
        v-model="searchQuery"
        type="text"
        placeholder="Tìm theo tiêu đề tin hoặc tên doanh nghiệp..."
        class="search-input"
        @keyup.enter="loadJobs"
      />
      <button type="button" @click="loadJobs" class="btn-filter">Tìm kiếm</button>
    </div>

    <div v-if="loading" class="state-panel loading">Đang tải danh sách tin tuyển dụng...</div>
    <div v-else-if="error" class="state-panel error">{{ error }}</div>

    <div v-else-if="jobs.length" class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Tiêu đề công việc</th>
            <th>Doanh nghiệp</th>
            <th>Trạng thái</th>
            <th v-if="activeTab === 'hidden'">Lý do bị ẩn</th>
            <th v-else>Loại / Ngày gửi</th>
            <th class="text-right">Thao tác</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="job in jobs" :key="job.id">
            <td class="font-bold text-dark">
              {{ job.title }}
            </td>
            <td>
              <div class="comp-cell">
                <span class="company-name">{{ job.company?.company_name || 'Doanh nghiệp' }}</span>
                <StatusBadge
                  v-if="job.company?.verification_status"
                  :status="job.company.verification_status"
                  domain="verification"
                />
              </div>
            </td>
            <td>
              <div class="badges-col">
                <StatusBadge :status="job.review_status" domain="review" />
                <StatusBadge :status="job.publication_status" domain="publication" />
              </div>
            </td>
            <td v-if="activeTab === 'hidden'" class="text-sm reason-cell">
              {{ job.hidden_reason || '—' }}
            </td>
            <td v-else class="text-sm text-muted">
              <span v-if="job.has_pending_revision" class="queue-badge revision">
                Chỉnh sửa tin đang hoạt động
              </span>
              <span v-else-if="job.review_status === 'pending'" class="queue-badge new-job">
                Tin mới
              </span>
              <div class="date-sub">
                {{ formatDate(job.has_pending_revision ? job.pending_revision_submitted_at : job.created_at) }}
              </div>
            </td>
            <td class="text-right">
              <router-link :to="`/admin/jobs/${job.id}`" class="btn-review">
                {{ activeTab === 'hidden' ? 'Chi tiết / Gỡ ẩn →' : 'Kiểm duyệt nội dung →' }}
              </router-link>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <EmptyState v-else text="Không có tin tuyển dụng nào trong mục này." />
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { adminApi } from '@/services/adminApi';
import StatusBadge from '@/components/common/StatusBadge.vue';
import EmptyState from '@/components/common/EmptyState.vue';

const activeTab = ref('pending');
const searchQuery = ref('');
const jobs = ref([]);
const summary = ref({
  pending_total: 0,
  hidden_total: 0,
  active_total: 0,
  rejected_total: 0,
  expired_total: 0,
});
const loading = ref(true);
const error = ref('');

const loadJobs = async () => {
  loading.value = true;
  error.value = '';
  try {
    const res = await adminApi.listJobs({
      status: activeTab.value,
      search: searchQuery.value.trim(),
      page_size: 30,
    });
    const data = res.data || {};
    jobs.value = data.items || [];
    summary.value = data.summary || summary.value;
  } catch (err) {
    error.value = err.message || 'Không thể tải danh sách tin tuyển dụng.';
  } finally {
    loading.value = false;
  }
};

const switchTab = (tab) => {
  if (activeTab.value === tab) return;
  activeTab.value = tab;
  loadJobs();
};

const formatDate = (ds) => (ds ? new Date(ds).toLocaleDateString('vi-VN') : '—');

onMounted(loadJobs);
</script>

<style scoped>
.admin-jobs-page {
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
  flex-wrap: wrap;
  gap: 0.5rem;
  border-bottom: 2px solid #e2e8f0;
  margin-bottom: 1rem;
}

.tab-btn {
  padding: 0.65rem 1rem;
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
  gap: 0.65rem;
  margin-bottom: 1rem;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  padding: 0.75rem 1rem;
  border-radius: 0.5rem;
}

.search-input {
  flex: 1;
  padding: 0.45rem 0.75rem;
  border: 1px solid #cbd5e1;
  border-radius: 0.375rem;
  font-size: 0.875rem;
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

.comp-cell {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.25rem;
}

.company-name {
  color: #334155;
  font-weight: 500;
}

.badges-col {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.3rem;
}

.reason-cell {
  color: #b91c1c;
  max-width: 260px;
}

.date-sub {
  margin-top: 0.25rem;
  font-size: 0.75rem;
}

.font-bold { font-weight: 700; }
.text-dark { color: #0f172a; }
.text-right { text-align: right; }
.text-muted { color: #64748b; }
.text-sm { font-size: 0.8125rem; }

.btn-review {
  display: inline-block;
  background-color: #eff6ff;
  color: #1d4ed8;
  padding: 0.375rem 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.8125rem;
  font-weight: 600;
  text-decoration: none;
  border: 1px solid #bfdbfe;
  white-space: nowrap;
}

.state-panel {
  padding: 2rem;
  text-align: center;
  border-radius: 0.5rem;
}

.state-panel.loading { color: #0284c7; background: #f0f9ff; }
.state-panel.error { color: #b91c1c; background: #fef2f2; border: 1px solid #fecaca; }

.queue-badge {
  display: inline-block;
  padding: 0.2rem 0.6rem;
  border-radius: 9999px;
  font-size: 0.75rem;
  font-weight: 700;
}

.queue-badge.new-job {
  background: #e0f2fe;
  color: #0369a1;
}

.queue-badge.revision {
  background: #fef3c7;
  color: #b45309;
}
</style>
