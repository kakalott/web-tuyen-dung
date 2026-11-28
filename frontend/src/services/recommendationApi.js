import { apiClient } from './apiClient';

export const recommendationApi = {
  // API-AI-01: Gợi ý việc làm theo CV đã confirmed
  getRecommendations: (cvId) => apiClient.request('GET', `/candidate/recommendations?cv_id=${cvId}`),

  // Đánh giá CV phù hợp nhất theo lô cho trang danh sách việc làm (P-PUB-01)
  getBestMatchesForJobs: (jobIds) =>
    apiClient.request('POST', '/candidate/jobs/best-matches', { job_ids: jobIds }),

  // Đánh giá CV phù hợp nhất cho trang chi tiết việc làm (P-PUB-02)
  getBestMatchForJob: (jobId) =>
    apiClient.request('GET', `/candidate/jobs/${jobId}/best-match`),
};
