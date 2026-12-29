# Responsive Design and Accessibility

## 1. Viewports and strategy
Mobile-first Bootstrap 5; confirm appearance at representative viewport widths 360–430 px (phone), 768–1024 px (tablet), 1280–1920 px (desktop), plus browser zoom and landscape orientations. Target functional parity rather than identical layouts.

## 2. Component behavior
| Component | Phone | Tablet | Desktop |
|---|---|---|---|
| Sidebar | Off-canvas menu with focus trap | Collapsible drawer | Persistent navigation |
| KPI cards | One per row | Two per row | 3–4 per row |
| Task cards | Stacked, primary CTA visible | Two columns when appropriate | Table/cards with filters |
| Group member picker | Searchable stacked entries | Compact list | Multi-column with skill preview |
| Proposal review | Safe download or device-supported preview; decision form below | Preview then form | Side-by-side PDF + decision form |
| Status/notification | Short readable labels | Regular labels | Regular labels + details |
| Data tables | Horizontal scroll or card transformation | Scroll with sticky headers | Full paginated table |
| Dashboard filter bar | Stacked vertical inputs | 2-3 column grid | Inline flex row with auto submit |
| Analytics charts | Full-width single column, touch tooltips | 1-2 columns | 2-3 columns responsive grid |
| Report viewer & export | Stacked KPIs, horizontal scroll table | Scrollable table with sticky header | Full wide table with quick export actions |
| Printable reports | Screen-adapted preview | Screen-adapted preview | Clean A4 print layout with headers/signatures |
| Audit log viewer | Stacked filters, card-like rows | Searchable table | Paginated table (25/page) + JSON modal |

## 3. Accessibility requirements
- Visible field labels; inputs usable by keyboard and assistive technology.
- Contrast meets WCAG AA target for normal text and UI states; never represent approval vs rejection by color only.
- Touch target approximately 44×44 CSS px for primary interactive elements where practical.
- No hover-only information; explicit actionable feedback.
- Validation summary with field-level errors; form focus moves appropriately after submission failure.
- PDF preview always has accessible download alternative.
- Status updates announced politely and don't erase user-entered text.

## 4. Content optimization
Handle long names, group titles, rolled-over academic dates, lengthy feedback and multi-line task descriptions without clipping. Show one clear deadline including local timezone. Preserve all permission restrictions across breakpoints: hiding a button on mobile is not a security check.

## 5. Performance considerations
Serve compressed static assets, responsive images, lazy-load nonessential charts, paginate directories, keep JS minimal and avoid rendering all historical task records at once. Test on mid-range phones and slow connections.

## 6. Responsive acceptance checklist
Registration works on phone; leader uploads PDF on mobile; supervisor can review and decide using tablet; tasks are readable without zoom; off-canvas closes by Escape; navigation remains operable with keyboard; reports remain accessible without broken table headers.
