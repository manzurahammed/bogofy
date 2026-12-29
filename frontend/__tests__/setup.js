import '@testing-library/jest-dom';

// WordPress's runtime i18n, untranslated, as the i18n shim finds it on
// window.wp. sprintf handles %s, %d, %f and numbered %1$s placeholders.
window.wp = {
  i18n: {
    __: (text) => text,
    _x: (text) => text,
    _n: (single, plural, number) => (number === 1 ? single : plural),
    _nx: (single, plural, number) => (number === 1 ? single : plural),
    isRTL: () => false,
    sprintf: (format, ...args) => {
      let next = 0;
      return format.replace(/%(?:(\d+)\$)?([sdf%])/g, (match, position, type) => {
        if (type === '%') return '%';
        const value = args[position ? Number(position) - 1 : next++];
        return type === 'd' ? String(parseInt(value, 10)) : String(value);
      });
    },
  },
};

// Mock window.bogoAdmin
window.bogoAdmin = {
  apiUrl: 'http://localhost/wp-json/bogofy/v1',
  nonce: 'test-nonce',
  adminUrl: 'http://localhost/wp-admin/',
  pluginUrl: 'http://localhost/wp-content/plugins/bogofy/',
};

// Mock window.location
delete window.location;
window.location = {
  href: 'http://localhost/wp-admin/admin.php?page=bogofy',
  search: '?page=bogofy',
  assign: jest.fn(),
};

// Mock matchMedia
Object.defineProperty(window, 'matchMedia', {
  writable: true,
  value: jest.fn().mockImplementation((query) => ({
    matches: false,
    media: query,
    onchange: null,
    addListener: jest.fn(),
    removeListener: jest.fn(),
    addEventListener: jest.fn(),
    removeEventListener: jest.fn(),
    dispatchEvent: jest.fn(),
  })),
});
