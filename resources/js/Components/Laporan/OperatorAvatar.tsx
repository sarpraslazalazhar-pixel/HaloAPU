import React, { useEffect, useState } from 'react';

interface OperatorAvatarProps {
  name: string;
  username: string;
  avatarUrl?: string | null;
  size?: 'sm' | 'lg';
}

function getInitials(name: string, username: string): string {
  const clean = name.trim();

  if (clean !== '') {
    return clean
      .split(/\s+/)
      .map((part) => part[0] ?? '')
      .slice(0, 2)
      .join('')
      .toUpperCase();
  }

  return username.substring(0, 2).toUpperCase();
}

export default function OperatorAvatar({
  name,
  username,
  avatarUrl,
  size = 'sm',
}: OperatorAvatarProps) {
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    setFailed(false);
  }, [avatarUrl]);

  const sizeClass = size === 'lg' ? 'w-12 h-12 text-base' : 'w-9 h-9 text-xs';

  if (avatarUrl && !failed) {
    return (
      <img
        src={avatarUrl}
        alt={name}
        onError={() => setFailed(true)}
        className={`${sizeClass} rounded-full object-cover border border-slate-200 shadow-sm shrink-0 bg-slate-100`}
      />
    );
  }

  const fallbackTheme =
    size === 'lg'
      ? 'bg-gradient-to-br from-sky-500 to-indigo-600 text-white shadow-sm'
      : 'bg-sky-100 text-sky-700';

  return (
    <div
      className={`${sizeClass} rounded-full font-bold flex items-center justify-center shrink-0 ${fallbackTheme}`}
    >
      {getInitials(name, username)}
    </div>
  );
}
