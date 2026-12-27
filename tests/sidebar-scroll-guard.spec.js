// The sidebar keeps scrolling, and Log Out stays at the foot of the window, on
// screens whose own script tries to scroll the menu for itself.
//
// SureCart's newer screens (Products and the rest, SureCart 5.x) listen for the
// wheel on #adminmenumain. Whenever the menu's foot is even a fraction of a
// pixel below the window, they cancel the wheel and move the menu with a
// transform instead. Cancelling the wheel froze our own scrolling sidebar, and
// the transform dragged the pinned Log Out row up over the menu with it.
//
// The page below stands in for that script: the same listener on the same
// element, doing the same two things.
import {
  test,
  expect,
  isPlaceholder,
  ADMIN_USER,
  ADMIN_PASS,
  DASH_PATH,
  login,
  setFeature,
  featureIsOn,
  saveEnhancements,
  restoreAll,
  openSectionFor,
} from './helpers.js';

const ENHANCEMENTS = '/wp-admin/admin.php?page=blueworx-labs-wordpress';

// Short enough that the expanded menu always has more to scroll to.
const VIEWPORT = { width: 1280, height: 520 };

/**
 * Adds a wheel listener to #adminmenumain that behaves like SureCart's: it
 * cancels the wheel and writes a translate onto #adminmenuwrap instead.
 */
async function addHostileWheel(page) {
  await page.evaluate(() => {
    const main = document.getElementById('adminmenumain');
    const wrap = document.getElementById('adminmenuwrap');
    let offset = 0;

    window.bwHostileWheelRan = 0;

    main.addEventListener(
      'wheel',
      (event) => {
        window.bwHostileWheelRan += 1;
        event.preventDefault();
        offset -= event.deltaY;
        wrap.style.transform = `translateY(${offset}px)`;
      },
      { passive: false }
    );

    // Its resize and focus handlers put a translate back on their own too.
    wrap.style.transform = 'translateY(-120px)';
  });
}

/**
 * Where the pinned rows and the menu's scroll stand now.
 */
async function readSidebar(page) {
  return page.evaluate(() => {
    const wrap = document.getElementById('adminmenuwrap');
    const logout = document.querySelector('#adminmenu li.bw-logout');

    return {
      scrollTop: wrap.scrollTop,
      canScroll: wrap.scrollHeight > wrap.clientHeight,
      transform: getComputedStyle(wrap).transform,
      logoutBottom: logout.getBoundingClientRect().bottom,
      windowHeight: window.innerHeight,
    };
  });
}

/**
 * Scrolls the sidebar to its end and measures the space between the last menu
 * item and the first of the rows pinned to the foot of the window.
 */
async function gapAtTheEnd(page) {
  return page.evaluate(() => {
    const wrap = document.getElementById('adminmenuwrap');
    wrap.scrollTop = wrap.scrollHeight;

    const items = Array.from(document.querySelectorAll('#adminmenu > li.menu-top')).filter((li) => li.offsetHeight);
    const last = items[items.length - 1].getBoundingClientRect();
    const pinned = Array.from(document.querySelectorAll('#adminmenu li.bw-logout, #adminmenu li.bw-viewasrow'));
    const top = Math.min(...pinned.map((row) => row.getBoundingClientRect().top));

    return top - last.bottom;
  });
}

test.describe('Sidebar scrolling on screens that fight it', () => {
  test.skip(
    isPlaceholder || !ADMIN_USER || !ADMIN_PASS,
    'No real staging/preview URL and/or WP_ADMIN_USER / WP_ADMIN_PASS configured yet.'
  );

  test('the wheel still scrolls the sidebar and Log Out stays at the foot of the window', async ({ page }) => {
    await page.setViewportSize(VIEWPORT);
    await login(page);
    await page.goto(DASH_PATH);

    const before = await readSidebar(page);
    expect(before.canScroll, 'the menu must be taller than the window for this test to mean anything').toBe(true);

    await addHostileWheel(page);

    // A translate written straight onto the menu is ignored.
    const moved = await readSidebar(page);
    expect(moved.transform).toBe('none');
    expect(Math.abs(moved.logoutBottom - moved.windowHeight)).toBeLessThan(1);

    const box = await page.locator('#adminmenuwrap').boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + 150);
    await page.mouse.wheel(0, 200);

    await expect.poll(async () => (await readSidebar(page)).scrollTop).toBeGreaterThan(0);

    const after = await readSidebar(page);
    expect(after.transform).toBe('none');
    expect(Math.abs(after.logoutBottom - after.windowHeight)).toBeLessThan(1);

    // The other script never got the wheel, so it had nothing to cancel.
    expect(await page.evaluate(() => window.bwHostileWheelRan)).toBe(0);
  });

  test('scrolled to the end, the last item sits just above the pinned rows, with no empty band', async ({ page }) => {
    // Three saves of the Enhancements screen, on a slow local server.
    test.slow();
    await page.setViewportSize(VIEWPORT);
    await login(page);
    await page.goto(ENHANCEMENTS);
    await openSectionFor(page, 'view_as_role');
    const viewAsWasOn = await featureIsOn(page, 'view_as_role');

    await restoreAll([
      [
        'measure both ways',
        async () => {
          for (const on of [false, true]) {
            await page.goto(ENHANCEMENTS);
            await setFeature(page, 'view_as_role', on);
            await saveEnhancements(page);
            await page.goto(DASH_PATH);
            await expect(page.locator('#adminmenu li.bw-viewasrow')).toHaveCount(on ? 1 : 0);

            const gap = await gapAtTheEnd(page);
            // Clear of the pinned rows, never under them, and no band above them.
            expect(gap, `role switcher ${on ? 'on' : 'off'}`).toBeGreaterThanOrEqual(0);
            expect(gap, `role switcher ${on ? 'on' : 'off'}`).toBeLessThanOrEqual(8);
          }
        },
      ],
      [
        'restore',
        async () => {
          await page.goto(ENHANCEMENTS);
          await setFeature(page, 'view_as_role', viewAsWasOn);
          await saveEnhancements(page);
        },
      ],
    ]);
  });

  test('on a phone the menu drawer and the page show no scroll bars, and still scroll', async ({ page }) => {
    await page.setViewportSize({ width: 372, height: 640 });
    await login(page);
    await page.goto(ENHANCEMENTS);
    await expect(page.locator('html.bw-drawer-ready')).toHaveCount(1);

    await page.locator('[data-blueworx-drawer-toggle]').click();
    await expect(page.locator('#adminmenumain')).toBeVisible();

    const drawer = await page.locator('#adminmenumain').evaluate((el) => ({
      overflows: el.scrollHeight > el.clientHeight,
      // A drawn scroll bar takes its width out of the box's inside.
      bar: el.offsetWidth - el.clientWidth,
      style: getComputedStyle(el).scrollbarWidth,
    }));
    expect(drawer.overflows, 'the drawer must be taller than the window for this to mean anything').toBe(true);
    expect(drawer.style).toBe('none');
    expect(drawer.bar).toBe(0);

    // Still scrolls by touch, wheel or keys.
    const box = await page.locator('#adminmenumain').boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.wheel(0, 300);
    await expect.poll(() => page.locator('#adminmenumain').evaluate((el) => el.scrollTop)).toBeGreaterThan(0);

    // And none anywhere else in the admin either: the page itself, and any box
    // that scrolls inside it.
    const page_ = await page.evaluate(() => ({
      root: getComputedStyle(document.documentElement).scrollbarWidth,
      inner: getComputedStyle(document.querySelector('#wpbody-content')).scrollbarWidth,
    }));
    expect(page_.root).toBe('none');
    expect(page_.inner).toBe('none');
  });
});
