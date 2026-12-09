// components/SettingsProvider.jsx
import React, { createContext, useState, useContext } from 'react';

export const SettingsContext = createContext();

export const SettingsProvider = ({ children }) => {
  const [settings] = useState(() => (typeof window !== 'undefined' ? (window.__APP_SETTINGS || null) : null));
  const loading = false;

  return (
    <SettingsContext.Provider value={{ settings, loading }}>
      {children}
    </SettingsContext.Provider>
  );
};

// Add the hook to the same file
export const useSettings = () => {
  const context = useContext(SettingsContext);
  if (context == undefined) {
    throw new Error('useSettings must be used within a SettingsProvider');
  }
  return context;
};
