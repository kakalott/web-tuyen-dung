<template>
  <section class="best-match-panel">
    <!-- Khách chưa đăng nhập -->
    <div v-if="!isAuthenticated" class="notice-box guest-box">
      <div class="notice-text">
        <strong>🤖 Đánh giá độ phù hợp AI</strong>
        <p>Đăng nhập tài khoản Ứng viên để AI đánh giá độ phù hợp CV của bạn với công việc này.</p>
      </div>
      <router-link :to="`/login?redirect=/jobs/${jobId}`" class="btn-login-cta">
        Đăng nhập ngay →
      </router-link>
    </div>

    <!-- Không phải ứng viên (vd company/admin) -> ẩn gọn -->
    <template v-else-if="role === 'candidate'">
      <div v-if="loading" class="notice-box loading-box">
        ⏳ AI đang đánh giá độ phù hợp các CV đã xác nhận của bạn...
      </div>

      <div v-else-if="!hasConfirmedCv" class="notice-box empty-cv-box">
        <div class="notice-text">
          <strong>📄 Chưa có CV đã xác nhận</strong>
          <p>Hãy tải lên và xác nhận kỹ năng CV để AI đánh giá độ phù hợp và chọn sẵn CV tốt nhất khi ứng tuyển.</p>
        </div>
        <router-link to="/candidate/cvs" class="btn-cv-cta">
          Quản lý CV →
        </router-link>
      </div>

      <div v-else-if="aiUnavailable && !bestMatch" class="notice-box unavailable-box">
        <strong>🤖 Dịch vụ AI tạm thời gián đoạn</strong>
        <p>Hệ thống chấm điểm AI đang tạm bận. Bạn vẫn có thể xem chi tiết tin và nộp hồ sơ ứng tuyển bình thường.</p>
      </div>

      <div v-else-if="bestMatch" class="match-result-wrapper">
        <div class="match-summary-header">
          <div class="summary-left">
            <div class="score-pill-row">
              <span class="big-score">{{ formatScore(bestMatch.match_score) }}%</span>
              <span :class="['suitability-badge', `level-${bestMatch.suitability?.level || 'not_suitable'}`]">
                {{ bestMatch.suitability?.label || 'Đánh giá AI' }}
              </span>
            </div>
            <p class="suitability-msg">{{ bestMatch.suitability?.message }}</p>
            <p class="best-cv-line">
              CV phù hợp nhất: <strong>{{ bestMatch.best_cv?.original_filename }}</strong>
            </p>
            <p class="ai-disclaimer">
              * Kết quả đánh giá từ AI chỉ mang tính tham khảo hỗ trợ quyết định.
            </p>
          </div>
        </div>

        <ScoreBreakdown :match-result="bestMatch" />

        <!-- Bảng so sánh nhiều CV nếu có >= 2 CV confirmed -->
        <div v-if="cvScores && cvScores.length >= 2" class="cv-compare-box">
          <h4 class="compare-title">So sánh độ phù hợp giữa các CV của bạn:</h4>
          <ul class="compare-list">
            <li
              v-for="(item, idx) in cvScores"
              :key="item.cv_id"
              :class="['compare-item', { top: idx === 0 }]"
            >
              <span class="compare-name">
                {{ idx === 0 ? '★ ' : '' }}{{ item.original_filename }}
              </span>
              <span class="compare-right">
                <strong>{{ formatScore(item.match_score) }}%</strong>
                <span :class="['mini-badge', `level-${item.suitability?.level || 'not_suitable'}`]">
                  {{ item.suitability?.label }}
                </span>
              </span>
            </li>
          </ul>
        </div>
      </div>
    </template>
  </section>
</template>

<script setup>
import ScoreBreakdown from '@/components/common/ScoreBreakdown.vue';

defineProps({
  jobId: { type: [String, Number], required: true },
  isAuthenticated: { type: Boolean, default: false },
  role: { type: String, default: '' },
  loading: { type: Boolean, default: false },
  hasConfirmedCv: { type: Boolean, default: false },
  aiUnavailable: { type: Boolean, default: false },
  bestMatch: { type: Object, default: null },
  cvScores: { type: Array, default: () => [] },
});

const formatScore = (val) => {
  if (val === null || val === undefined) return '0';
  return Math.round(Number(val) * 10) / 10;
};
</script>

<style scoped>
.best-match-panel {
  margin-bottom: 1.5rem;
}

.notice-box {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 1rem 1.25rem;
  border-radius: 0.5rem;
  border: 1px solid #e2e8f0;
  background: #ffffff;
}

.guest-box {
  background: #f0f9ff;
  border-color: #bae6fd;
}

.loading-box {
  background: #eff6ff;
  border-color: #bfdbfe;
  color: #1d4ed8;
  font-size: 0.9rem;
  font-weight: 500;
}

.empty-cv-box {
  background: #fffbeb;
  border-color: #fde68a;
}

.unavailable-box {
  background: #f8fafc;
  border-color: #cbd5e1;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.35rem;
}

.notice-text strong {
  display: block;
  color: #0f172a;
  font-size: 0.95rem;
  margin-bottom: 0.2rem;
}

.notice-text p,
.unavailable-box p {
  margin: 0;
  font-size: 0.85rem;
  color: #475569;
}

.btn-login-cta,
.btn-cv-cta {
  padding: 0.5rem 1rem;
  border-radius: 0.375rem;
  background: #0284c7;
  color: #ffffff;
  text-decoration: none;
  font-size: 0.85rem;
  font-weight: 600;
  white-space: nowrap;
}

.btn-login-cta:hover,
.btn-cv-cta:hover {
  background: #0369a1;
}

.match-result-wrapper {
  background: #ffffff;
  border: 1.5px solid #bae6fd;
  border-radius: 0.5rem;
  padding: 1.25rem;
  display: flex;
  flex-direction: column;
  gap: 1rem;
  box-shadow: 0 2px 8px rgba(2, 132, 199, 0.06);
}

.match-summary-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1rem;
}

.score-pill-row {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-bottom: 0.35rem;
}

.big-score {
  font-size: 1.75rem;
  font-weight: 800;
  color: #0f172a;
}

.suitability-badge,
.mini-badge {
  padding: 0.25rem 0.7rem;
  border-radius: 9999px;
  font-size: 0.78rem;
  font-weight: 700;
}

.level-very_suitable {
  background: #dcfce7;
  color: #166534;
}

.level-suitable {
  background: #dbeafe;
  color: #1d4ed8;
}

.level-partially_suitable {
  background: #fef3c7;
  color: #b45309;
}

.level-not_suitable {
  background: #f1f5f9;
  color: #475569;
}

.suitability-msg {
  margin: 0 0 0.35rem;
  font-size: 0.9rem;
  color: #1e293b;
}

.best-cv-line {
  margin: 0 0 0.25rem;
  font-size: 0.875rem;
  color: #0369a1;
}

.ai-disclaimer {
  margin: 0;
  font-size: 0.75rem;
  color: #64748b;
  font-style: italic;
}

.cv-compare-box {
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 0.375rem;
  padding: 0.85rem 1rem;
}

.compare-title {
  margin: 0 0 0.5rem;
  font-size: 0.85rem;
  font-weight: 700;
  color: #334155;
}

.compare-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}

.compare-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.75rem;
  font-size: 0.83rem;
  color: #334155;
  padding: 0.3rem 0.5rem;
  border-radius: 0.25rem;
}

.compare-item.top {
  background: #eff6ff;
  font-weight: 600;
  color: #0f172a;
}

.compare-right {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  flex-shrink: 0;
}
</style>
