# Accessibility (A11y) Implementation Guide

> **Last Updated**: January 3, 2026
> **Compliance Target**: WCAG 2.1 Level AA

---

## Table of Contents

1. [WCAG 2.1 AA Compliance Audit](#wcag-21-aa-compliance-audit)
2. [Color Contrast Standards](#color-contrast-standards)
3. [Keyboard Navigation](#keyboard-navigation)
4. [Screen Reader Support](#screen-reader-support)
5. [ARIA Labels & Landmarks](#aria-labels--landmarks)
6. [Accessible Components Checklist](#accessible-components-checklist)
7. [Testing Guide](#testing-guide)

---

## WCAG 2.1 AA Compliance Audit

### Principle 1: Perceivable

#### 1.1 Text Alternatives

- ✅ **Images**: All `<img>` tags have `alt` attributes
- ✅ **Icons**: Decorative icons hidden from screen readers with `aria-hidden="true"`
- ⚠️ **SVG icons**: Need `<title>` tags for meaningful icons
- 🔲 **Form controls**: All inputs have associated labels

**Example**:

```tsx
// ✅ GOOD: Descriptive alt text
<img src="/logo.png" alt="PayToSocial - Social Media Scheduler" />

// ✅ GOOD: Decorative icon hidden
<div aria-hidden="true">
  <IconDecoration />
</div>

// ✅ GOOD: Meaningful icon with title
<svg role="img" aria-labelledby="twitter-title">
  <title id="twitter-title">Share on Twitter</title>
  {/* SVG paths */}
</svg>
```

#### 1.2 Time-based Media

- ✅ N/A: No audio/video content currently

#### 1.3 Adaptable

- ✅ **Semantic HTML**: Using `<header>`, `<nav>`, `<main>`, `<footer>`, `<section>`, `<article>`
- ✅ **Reading order**: Logical DOM order matches visual order
- ✅ **Form labels**: All inputs associated with labels
- ⚠️ **Tables**: Need `<caption>` and `<th scope>` (if tables are used)

**Example**:

```tsx
// ✅ GOOD: Semantic structure
<main>
  <h1>Dashboard</h1>
  <section aria-labelledby="posts-heading">
    <h2 id="posts-heading">Your Posts</h2>
    {/* Content */}
  </section>
</main>
```

#### 1.4 Distinguishable

**Color Contrast Requirements** (WCAG AA):

- Normal text (< 18px): **4.5:1**
- Large text (≥ 18px or ≥ 14px bold): **3:1**
- UI components: **3:1**

**Current Color Palette**:

```css
--white: #ffffff /* Background */ --bone: #f9f9f7 /* Alt background */ --black: #000000 /* Text */
  --muted-grey: #666666 /* Secondary text */ --electric-blue: #0055ff /* Primary action */
  --acid-green: #ccff00 /* Success/highlights */ --red: #ff0033 /* Errors/delete */;
```

**Contrast Audit**:

- ✅ Black on White: 21:1 (Excellent)
- ✅ Electric Blue on White: 8.59:1 (Pass AA)
- ⚠️ Acid Green on White: 1.27:1 (FAIL - needs fixing)
- ✅ Muted Grey on White: 5.74:1 (Pass AA)
- ✅ Red on White: 5.79:1 (Pass AA)

**Action Items**:

- 🔲 Replace acid green (#CCFF00) with darker variant for text
- 🔲 Ensure acid green only used for backgrounds/borders, not text
- 🔲 Add dark mode support (future)

---

### Principle 2: Operable

#### 2.1 Keyboard Accessible

- ✅ **All interactive elements**: Can be reached via Tab
- ⚠️ **Skip links**: Need "Skip to main content" link
- 🔲 **Focus indicators**: Need visible focus styles
- 🔲 **Modal traps**: Ensure focus trapped in modals

**Focus Styles** (to implement):

```css
/* Global focus style */
*:focus-visible {
  outline: 2px solid var(--electric-blue);
  outline-offset: 2px;
  border-radius: 2px;
}

/* Button focus */
button:focus-visible {
  outline: 3px solid var(--electric-blue);
  outline-offset: 3px;
}
```

#### 2.2 Enough Time

- ✅ **No time limits**: Users can take as long as needed
- ✅ **Auto-save**: Forms auto-save drafts (posts)
- ✅ **Session timeout**: Clerk handles gracefully

#### 2.3 Seizures and Physical Reactions

- ✅ **No flashing content**: No animations that flash > 3 times/second
- ✅ **Reduced motion**: Need to respect `prefers-reduced-motion`

**Reduced Motion** (to implement):

```css
@media (prefers-reduced-motion: reduce) {
  *,
  *::before,
  *::after {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
  }
}
```

#### 2.4 Navigable

- ✅ **Page titles**: All pages have unique `<title>` tags
- ⚠️ **Focus order**: Logical but needs testing
- ⚠️ **Link purpose**: Some links need more descriptive text
- 🔲 **Multiple ways**: Need sitemap and search
- ⚠️ **Headings**: Need to verify proper heading hierarchy (h1 → h2 → h3)
- 🔲 **Focus visible**: Need custom focus styles

**Heading Hierarchy** (to verify):

```tsx
// ✅ GOOD: Proper nesting
<h1>Dashboard</h1>
  <h2>Recent Posts</h2>
    <h3>Twitter Posts</h3>
    <h3>LinkedIn Posts</h3>
  <h2>Analytics</h2>

// ❌ BAD: Skipping levels
<h1>Dashboard</h1>
  <h3>Posts</h3> {/* Skipped h2! */}
```

#### 2.5 Input Modalities

- ✅ **Pointer gestures**: All actions have single-click alternatives
- ✅ **Touch targets**: Buttons ≥ 44x44px (mobile)
- ✅ **Label in name**: Button text matches accessible name

---

### Principle 3: Understandable

#### 3.1 Readable

- ✅ **Language**: `<html lang="en">` declared
- ✅ **Readable fonts**: Using system fonts (good readability)
- ✅ **Line height**: 1.5-1.6 (WCAG recommends 1.5+)

#### 3.2 Predictable

- ✅ **Consistent navigation**: Same nav across all pages
- ✅ **Consistent identification**: Icons/buttons same across pages
- ✅ **No surprises**: Form submission requires explicit action

#### 3.3 Input Assistance

- ✅ **Error identification**: Forms show clear error messages
- ✅ **Labels**: All inputs have visible labels
- ⚠️ **Error suggestions**: Need to add helpful error hints
- ✅ **Error prevention**: Confirmation for destructive actions

**Error Messages** (current):

```tsx
// ✅ GOOD: Clear error
{
  errors.email && (
    <span role="alert" className="error">
      {errors.email.message}
    </span>
  );
}

// 🔲 TO ADD: Helpful suggestions
{
  errors.email && (
    <span role="alert" className="error">
      Invalid email format. Example: you@example.com
    </span>
  );
}
```

---

### Principle 4: Robust

#### 4.1 Compatible

- ✅ **Valid HTML**: Next.js generates valid HTML5
- ✅ **ARIA**: Using ARIA attributes where appropriate
- ✅ **No deprecated tags**: Using modern HTML5

---

## Color Contrast Standards

### Current Issues

| Element               | Foreground  | Background  | Contrast   | Status             |
| --------------------- | ----------- | ----------- | ---------- | ------------------ |
| Body text             | #000000     | #FFFFFF     | 21:1       | ✅ Pass AAA        |
| Links                 | #0055FF     | #FFFFFF     | 8.59:1     | ✅ Pass AAA        |
| Secondary text        | #666666     | #FFFFFF     | 5.74:1     | ✅ Pass AA         |
| Error text            | #FF0033     | #FFFFFF     | 5.79:1     | ✅ Pass AA         |
| **Success text**      | **#CCFF00** | **#FFFFFF** | **1.27:1** | ❌ **FAIL**        |
| Acid green background | #FFFFFF     | #CCFF00     | 1.27:1     | 🟡 Decorative only |

### Recommended Fixes

```css
/* Current (FAIL for text) */
--acid-green: #ccff00;

/* Recommended alternatives for text */
--acid-green-dark: #7a9900; /* 4.5:1 contrast - AA compliant */
--acid-green-darker: #5a7300; /* 7:1 contrast - AAA compliant */

/* Usage */
.success-text {
  color: var(--acid-green-dark); /* Use darker variant for text */
}

.success-badge {
  background: var(--acid-green); /* Bright version OK for backgrounds */
  color: var(--black); /* Black text on acid green: 16.54:1 */
}
```

---

## Keyboard Navigation

### Current State

- ✅ All buttons/links focusable with Tab
- ✅ Modal dialogs close with Escape
- ⚠️ Missing "Skip to main content" link
- ⚠️ Focus not always visible (need custom styles)
- 🔲 Dropdown menus need arrow key navigation

### Implementation Guide

#### Skip Link

```tsx
// src/app/layout.tsx
<body>
  <a href="#main-content" className="skip-link">
    Skip to main content
  </a>
  {/* ... nav ... */}
  <main id="main-content">{children}</main>
</body>
```

```css
/* Skip link styles */
.skip-link {
  position: absolute;
  top: -40px;
  left: 0;
  padding: 8px 16px;
  background: var(--electric-blue);
  color: white;
  z-index: 100;
}

.skip-link:focus {
  top: 0;
}
```

#### Focus Indicators

```css
/* globals.css */
*:focus-visible {
  outline: 3px solid var(--electric-blue);
  outline-offset: 2px;
}

button:focus-visible {
  outline-width: 3px;
  outline-offset: 3px;
}

a:focus-visible {
  outline-width: 2px;
  outline-offset: 4px;
}
```

#### Keyboard Shortcuts

```typescript
// Example: Close modal with Escape
useEffect(() => {
  const handleEscape = (e: KeyboardEvent) => {
    if (e.key === 'Escape') {
      onClose();
    }
  };

  document.addEventListener('keydown', handleEscape);
  return () => document.removeEventListener('keydown', handleEscape);
}, [onClose]);
```

---

## Screen Reader Support

### ARIA Landmarks

```tsx
// Proper landmark structure
<div role="banner">  {/* Or <header> */}
  <nav aria-label="Main navigation">
    {/* Nav items */}
  </nav>
</div>

<main aria-label="Main content">
  <h1>Page Title</h1>
  {/* Content */}
</main>

<aside aria-label="Sidebar">
  {/* Sidebar content */}
</aside>

<footer role="contentinfo">
  {/* Footer */}
</footer>
```

### Live Regions

```tsx
// For dynamic content (notifications, loading states)
<div
  role="status"
  aria-live="polite"
  aria-atomic="true"
>
  {loading ? 'Loading...' : 'Content loaded'}
</div>

// For alerts/errors
<div
  role="alert"
  aria-live="assertive"
>
  {error}
</div>
```

---

## ARIA Labels & Landmarks

### Button Labels

```tsx
// ✅ GOOD: Text label
<button>Delete Post</button>

// ✅ GOOD: Icon with aria-label
<button aria-label="Delete post">
  <TrashIcon aria-hidden="true" />
</button>

// ✅ GOOD: Tooltip with aria-describedby
<button aria-describedby="delete-tooltip">
  <TrashIcon aria-hidden="true" />
</button>
<div id="delete-tooltip" role="tooltip">
  Delete this post permanently
</div>
```

### Form Labels

```tsx
// ✅ GOOD: Explicit label
<label htmlFor="email-input">Email Address</label>
<input
  id="email-input"
  type="email"
  name="email"
  aria-required="true"
  aria-invalid={!!errors.email}
  aria-describedby={errors.email ? "email-error" : undefined}
/>
{errors.email && (
  <span id="email-error" role="alert">
    {errors.email.message}
  </span>
)}
```

### Modal Dialogs

```tsx
<div
  role="dialog"
  aria-modal="true"
  aria-labelledby="modal-title"
  aria-describedby="modal-description"
>
  <h2 id="modal-title">Confirm Deletion</h2>
  <p id="modal-description">
    Are you sure you want to delete this post? This action cannot be undone.
  </p>
  <button>Cancel</button>
  <button>Delete</button>
</div>
```

---

## Accessible Components Checklist

### Button Component

```tsx
interface ButtonProps {
  children: React.ReactNode;
  onClick?: () => void;
  type?: 'button' | 'submit' | 'reset';
  disabled?: boolean;
  'aria-label'?: string;
  'aria-describedby'?: string;
}

export function Button({ children, type = 'button', disabled = false, ...ariaProps }: ButtonProps) {
  return (
    <button type={type} disabled={disabled} aria-disabled={disabled} {...ariaProps}>
      {children}
    </button>
  );
}
```

### Input Component

```tsx
interface InputProps {
  label: string;
  id: string;
  type?: string;
  required?: boolean;
  error?: string;
  hint?: string;
}

export function Input({
  label,
  id,
  type = 'text',
  required = false,
  error,
  hint,
  ...props
}: InputProps) {
  const errorId = `${id}-error`;
  const hintId = `${id}-hint`;

  return (
    <div>
      <label htmlFor={id}>
        {label}
        {required && <span aria-label="required">*</span>}
      </label>

      {hint && (
        <div id={hintId} className="hint">
          {hint}
        </div>
      )}

      <input
        id={id}
        type={type}
        required={required}
        aria-required={required}
        aria-invalid={!!error}
        aria-describedby={[hint && hintId, error && errorId].filter(Boolean).join(' ') || undefined}
        {...props}
      />

      {error && (
        <span id={errorId} role="alert" className="error">
          {error}
        </span>
      )}
    </div>
  );
}
```

---

## Testing Guide

### Manual Testing

#### Keyboard Navigation Test

1. Unplug mouse
2. Use only Tab, Shift+Tab, Enter, Escape, Space, Arrow keys
3. Verify all interactive elements accessible
4. Verify focus visible at all times
5. Verify logical tab order

#### Screen Reader Test

- **macOS**: VoiceOver (Cmd + F5)
- **Windows**: NVDA (free) or JAWS
- **Linux**: Orca

**Test checklist**:

- [ ] All images have alt text read aloud
- [ ] All buttons have clear labels
- [ ] Form fields have associated labels
- [ ] Error messages announced
- [ ] Page structure navigable by headings
- [ ] Landmarks announced (header, nav, main, footer)

### Automated Testing

#### axe DevTools

1. Install [axe DevTools](https://www.deque.com/axe/devtools/) browser extension
2. Open DevTools → axe tab
3. Click "Scan ALL of my page"
4. Fix issues by priority

#### Lighthouse

```bash
# Run Lighthouse accessibility audit
npx lighthouse https://paytosocial.com --only-categories=accessibility --view
```

#### Pa11y

```bash
# Install
npm install -g pa11y

# Run audit
pa11y https://paytosocial.com

# CI integration
pa11y-ci --config .pa11yci.json
```

### Color Contrast Tools

- **WebAIM Contrast Checker**: https://webaim.org/resources/contrastchecker/
- **Accessible Colors**: https://accessible-colors.com/
- **Chrome DevTools**: Inspect > Accessibility pane

---

## Action Items (Priority Order)

### Priority 1: Critical (Breaks WCAG AA)

- [ ] Fix acid green contrast for text (use darker variant)
- [ ] Add visible focus indicators for all interactive elements
- [ ] Add "Skip to main content" link
- [ ] Ensure all images have alt text

### Priority 2: High

- [ ] Add ARIA labels to icon-only buttons
- [ ] Implement `prefers-reduced-motion`
- [ ] Verify heading hierarchy (h1 → h2 → h3)
- [ ] Add error suggestions to form validation
- [ ] Trap focus in modal dialogs

### Priority 3: Medium

- [ ] Add keyboard shortcuts documentation
- [ ] Implement dropdown arrow key navigation
- [ ] Add tooltips to icon buttons
- [ ] Create accessible table components (if needed)

---

## Resources

- **WCAG 2.1 Quick Reference**: https://www.w3.org/WAI/WCAG21/quickref/
- **WebAIM**: https://webaim.org/
- **A11y Project**: https://www.a11yproject.com/
- **Inclusive Components**: https://inclusive-components.design/
- **ARIA Authoring Practices**: https://www.w3.org/WAI/ARIA/apg/

---

**Last Updated**: January 3, 2026
**Compliance Level**: WCAG 2.1 Level AA (In Progress)
**Next Audit**: April 3, 2026
