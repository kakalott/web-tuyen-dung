<template>
  <div :class="['verification-banner', bannerClass]">
    <div class="banner-icon">{{ icon }}</div>
    <div class="banner-content">
      <h4 class="banner-title">{{ title }}</h4>
      <p class="banner-text">{{ message }}</p>
      <p v-if="note" class="banner-note">
        <strong>Ghi chú từ quản trị viên:</strong> {{ note }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  status: {
    type: String,
    default: 'unverified',
  },
  note: {
    type: String,
    default: '',
  },
  verifiedBy: {
    type: [Number, String, null],
    default: null,
  },
  requestStatus: {
    type: String,
    default: 'not_submitted',
  },
});

const isRevokedOrRejected = computed(
  () =>
    props.status !== 'verified' &&
    (props.requestStatus === 'rejected' ||
      props.requestStatus === 'needs_supplement' ||
      (props.verifiedBy !== null && props.verifiedBy !== undefined))
);

const bannerClass = computed(() => {
  if (props.status === 'verified') return 'banner-verified';
  if (props.requestStatus === 'rejected') return 'banner-revoked';
  if (props.requestStatus === 'needs_supplement') return 'banner-unverified';
  if (isRevokedOrRejected.value) return 'banner-revoked';
  return 'banner-unverified';
});

const icon = computed(() => {
  if (props.status === 'verified') return '✅';
  if (props.requestStatus === 'pending') return '⏳';
  if (props.requestStatus === 'needs_supplement') return '📝';
  if (isRevokedOrRejected.value) return '🚫';
  return '⚠️';
});

const title = computed(() => {
  if (props.status === 'verified') {
    return 'Doanh nghiệp đã được xác minh';
  }
  if (props.requestStatus === 'pending') {
    return 'Hồ sơ xác minh đang chờ kiểm duyệt';
  }
  if (props.requestStatus === 'needs_supplement') {
    return 'Hồ sơ xác minh cần bổ sung thông tin';
  }
  if (props.requestStatus === 'rejected') {
    return 'Hồ sơ xác minh bị từ chối / thu hồi';
  }
  if (isRevokedOrRejected.value) {
    return 'Doanh nghiệp đã bị thu hồi / chưa đạt xác minh';
  }
  return 'Chưa gửi hồ sơ xác minh doanh nghiệp';
});

const message = computed(() => {
  if (props.status === 'verified') {
    return 'Tài khoản của bạn đã được Admin kiểm duyệt. Bạn có toàn quyền đăng tin tuyển dụng và xem hồ sơ ứng viên.';
  }
  if (props.requestStatus === 'pending') {
    return 'Hồ sơ pháp lý của bạn đã được gửi và đang chờ Admin kiểm duyệt. Bạn vẫn có thể cập nhật thêm giấy tờ nếu cần.';
  }
  if (props.requestStatus === 'needs_supplement') {
    return 'Admin yêu cầu bổ sung thông tin hoặc giấy tờ pháp lý. Vui lòng cập nhật và gửi lại hồ sơ bên dưới.';
  }
  if (isRevokedOrRejected.value) {
    return 'Quyền xác minh doanh nghiệp đã bị thu hồi hoặc từ chối. Vui lòng cập nhật lại hồ sơ pháp lý theo ghi chú bên dưới để gửi xét duyệt lại.';
  }
  return 'Vui lòng điền đầy đủ thông tin pháp lý, tải lên giấy phép kinh doanh và bấm "Gửi yêu cầu xác minh" để mở khóa quyền đăng tin tuyển dụng.';
});
</script>

<style scoped>
.verification-banner {
  display: flex;
  gap: 1rem;
  padding: 1rem 1.25rem;
  border-radius: 0.5rem;
  border-left: 4px solid;
  margin-bottom: 1.5rem;
}

.banner-verified {
  background-color: #f0fdf4;
  border-color: #22c55e;
  color: #166534;
}

.banner-unverified {
  background-color: #fffbeb;
  border-color: #f59e0b;
  color: #92400e;
}

.banner-revoked {
  background-color: #fef2f2;
  border-color: #dc2626;
  color: #991b1b;
}

.banner-icon {
  font-size: 1.5rem;
  line-height: 1;
}

.banner-content {
  flex: 1;
}

.banner-title {
  font-weight: 700;
  font-size: 0.95rem;
  margin-bottom: 0.25rem;
}

.banner-text {
  font-size: 0.85rem;
  line-height: 1.4;
}

.banner-note {
  margin-top: 0.5rem;
  font-size: 0.85rem;
  padding-top: 0.5rem;
  border-top: 1px dashed rgba(0, 0, 0, 0.1);
}
</style>
