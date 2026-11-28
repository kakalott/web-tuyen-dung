/**
 * Whitelist Điều hướng Thông báo (Notification Router Whitelist)
 */
export function resolveNotificationRoute(notification, userRole = 'candidate') {
  if (!notification) return null;
  const { related_type: type, related_id: id } = notification;
  if (!id) return null;

  if (type === 'company') {
    if (userRole === 'admin') return `/admin/companies/${id}`;
    if (userRole === 'company') return '/company/profile';
    return null;
  }

  if (type === 'job') {
    if (userRole === 'admin') return `/admin/jobs/${id}`;
    if (userRole === 'company') {
      if (notification.event_type === 'job.changes_requested') {
        return `/company/jobs/${id}/edit`;
      }
      return `/company/jobs/${id}`;
    }
    return `/jobs/${id}`;
  }

  if (type === 'application' || type === 'interview') {
    if (userRole === 'company') return '/company/jobs';
    return '/candidate/applications';
  }

  return null;
}
