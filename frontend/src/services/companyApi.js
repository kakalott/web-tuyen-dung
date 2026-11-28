import { apiClient } from './apiClient';

export const companyApi = {
  // API-COM-01: Xem hồ sơ công ty
  getProfile: () => apiClient.request('GET', '/company/profile'),

  // API-COM-02: Cập nhật hồ sơ công ty
  updateProfile: (data) => apiClient.request('PATCH', '/company/profile', data),

  // Tải lên tài liệu pháp lý
  uploadDocument: (file, documentType) => {
    const formData = new FormData();
    formData.append('file', file);
    formData.append('document_type', documentType);
    return apiClient.request('POST', '/company/verification/documents', formData);
  },

  // Xóa tài liệu pháp lý
  deleteDocument: (docId) => apiClient.request('DELETE', `/company/verification/documents/${docId}`),

  // Xem tài liệu pháp lý qua Blob stream
  viewDocumentBlob: (docId) => apiClient.downloadBlob(`/company/verification/documents/${docId}/file`),

  // Gửi hoặc gửi lại hồ sơ xác minh
  submitVerification: (data) => apiClient.request('POST', '/company/verification/submit', data),
};
