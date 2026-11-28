<template>
  <section class="current-cv-card">
    <div class="card-top">
      <div class="card-heading">
        <span class="eyebrow">CV của tôi (Bản mới nhất)</span>
        <h2 class="cv-filename">
          {{ cv ? cv.original_filename : 'Chưa có CV nào được tải lên' }}
        </h2>
      </div>

      <button
        type="button"
        @click="$emit('open-upload')"
        class="btn-primary shrink-btn"
      >
        {{ cv ? '+ Tải lên CV mới' : '+ Tải lên CV PDF' }}
      </button>
    </div>

    <!-- Khi chưa có CV -->
    <div v-if="!cv" class="empty-box">
      <p class="empty-main">
        Tải lên file CV định dạng PDF để AI tự động trích xuất kỹ năng và hỗ trợ ứng tuyển nhanh.
      </p>
      <p class="empty-sub">Hỗ trợ file PDF có lớp văn bản (không hỗ trợ ảnh scan).</p>
    </div>

    <!-- Khi đã có CV -->
    <div v-else class="card-body">
      <div class="meta-row">
        <StatusBadge :status="cv.parse_status" domain="cv" />
        <span v-if="cv.review_status === 'confirmed'" class="review-pill confirmed">
          ✓ Đã xác nhận kỹ năng — Sẵn sàng ứng tuyển
        </span>
        <span v-else-if="cv.parse_status === 'processed'" class="review-pill pending">
          Chờ xác nhận kỹ năng
        </span>
        <span class="updated-at">Cập nhật lúc: {{ formatDate(cv.uploaded_at) }}</span>
      </div>

      <!-- Danh sách kỹ năng đi kèm CV -->
      <div class="skills-block">
        <p class="skills-label">Kỹ năng đi kèm CV này:</p>
        <div v-if="cv.skills?.length" class="skills-wrap">
          <span
            v-for="(skill, idx) in cv.skills"
            :key="skill.id || skill.name || idx"
            class="skill-chip"
          >
            {{ skill.name || skill }}
          </span>
        </div>
        <p v-else class="skills-empty">
          Chưa có kỹ năng nào. Hãy bấm "Kiểm tra &amp; Xác nhận kỹ năng".
        </p>
      </div>

      <!-- Nhóm nút thao tác -->
      <div class="actions-row">
        <router-link
          :to="`/candidate/cvs/${cv.id}/extraction`"
          class="btn-soft-primary"
        >
          {{ cv.review_status === 'confirmed' ? 'Xem / Chỉnh sửa kỹ năng' : 'Kiểm tra & Xác nhận kỹ năng' }}
        </router-link>

        <button
          type="button"
          @click="$emit('view-pdf', cv.id)"
          class="btn-outline"
        >
          Xem / Tải PDF gốc
        </button>
      </div>
    </div>
  </section>
</template>

<script setup>
import StatusBadge from '@/components/common/StatusBadge.vue';

defineProps({
  cv: { type: Object, default: null },
});

defineEmits(['open-upload', 'view-pdf']);

const formatDate = (iso) => (iso ? new Date(iso).toLocaleString('vi-VN') : '—');
</script>

<style scoped>
.current-cv-card {
  background: #ffffff;
  border: 1.5px solid #bfdbfe;
  border-radius: 0.75rem;
  box-shadow: 0 4px 14px rgba(37, 99, 235, 0.06);
  padding: 1.5rem;
  margin-bottom: 1.75rem;
}

.card-top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding-bottom: 1rem;
  border-bottom: 1px solid #e2e8f0;
}

.card-heading {
  min-width: 0;
  flex: 1;
}

.eyebrow {
  display: inline-block;
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #2563eb;
}

.cv-filename {
  margin: 0.25rem 0 0;
  font-size: 1.25rem;
  font-weight: 700;
  color: #0f172a;
  word-break: break-word;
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

.shrink-btn {
  flex-shrink: 0;
}

.empty-box {
  padding: 2.25rem 1rem;
  text-align: center;
  color: #64748b;
}

.empty-main {
  margin: 0 0 0.35rem;
  font-size: 0.9375rem;
}

.empty-sub {
  margin: 0;
  font-size: 0.8125rem;
  color: #94a3b8;
}

.card-body {
  padding-top: 1.15rem;
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.meta-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.65rem;
}

.review-pill {
  padding: 0.2rem 0.65rem;
  border-radius: 9999px;
  font-size: 0.75rem;
  font-weight: 600;
}

.review-pill.confirmed {
  background: #dcfce7;
  color: #166534;
}

.review-pill.pending {
  background: #fef3c7;
  color: #92400e;
}

.updated-at {
  font-size: 0.8125rem;
  color: #64748b;
}

.skills-block {
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
}

.skills-label {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #475569;
}

.skills-wrap {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}

.skill-chip {
  padding: 0.25rem 0.65rem;
  font-size: 0.8125rem;
  font-weight: 500;
  border-radius: 9999px;
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
}

.skills-empty {
  margin: 0;
  font-size: 0.875rem;
  color: #94a3b8;
  font-style: italic;
}

.actions-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
  padding-top: 0.25rem;
}

.btn-soft-primary {
  display: inline-block;
  padding: 0.5rem 1rem;
  border-radius: 0.5rem;
  background: #eff6ff;
  color: #1d4ed8;
  font-size: 0.875rem;
  font-weight: 600;
  text-decoration: none;
  border: 1px solid #bfdbfe;
  transition: background-color 0.15s;
}

.btn-soft-primary:hover {
  background: #dbeafe;
}

.btn-outline {
  background: #ffffff;
  color: #334155;
  border: 1px solid #cbd5e1;
  padding: 0.5rem 1rem;
  border-radius: 0.5rem;
  font-size: 0.875rem;
  font-weight: 500;
  cursor: pointer;
  transition: background-color 0.15s;
}

.btn-outline:hover {
  background: #f8fafc;
}
</style>
