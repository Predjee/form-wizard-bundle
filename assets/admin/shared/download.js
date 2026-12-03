// Saving a file the admin API answers with, under the name from its Content-Disposition header.
export const parseFilenameFromContentDisposition = (value, fallback) => {
  if (!value) return fallback;

  const star = value.match(/filename\*\s*=\s*UTF-8''([^;]+)/i);
  if (star && star[1]) {
    try {
      return decodeURIComponent(star[1].replace(/(^"|"$)/g, ''));
    } catch (e) {}
  }

  const normal = value.match(/filename\s*=\s*("?)([^";]+)\1/i);
  if (normal && normal[2]) return normal[2];

  return fallback;
};

export const triggerBrowserDownload = (blob, filename) => {
  const url = window.URL.createObjectURL(blob);
  try {
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  } finally {
    window.URL.revokeObjectURL(url);
  }
};
