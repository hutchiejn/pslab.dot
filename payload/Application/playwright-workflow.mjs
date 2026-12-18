import { chromium } from "playwright";

const baseURL = process.env.APP_URL || "http://pscriptlab.test";
const insights = { baseURL };

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });

try {
  await page.goto(baseURL, { waitUntil: "networkidle" });

  // Strategy grid snapshot
  const resultsText = await page.textContent('#resultsCount').catch(() => null);
  insights.resultsCount = resultsText ? resultsText.trim().replace(/\s+/g, ' ') : 'missing';
  insights.strategyCardCount = await page.$$('.ldp-strategy-item').then(els => els.length).catch(() => 0);

  // Search filter behaviour
  const searchInput = await page.$('#searchInput');
  if (searchInput) {
    await searchInput.fill('BTC');
    await page.waitForTimeout(700);
    const afterSearch = await page.textContent('#resultsCount').catch(() => null);
    insights.resultsAfterSearch = afterSearch ? afterSearch.trim().replace(/\s+/g, ' ') : 'missing';
    await page.click('#clearFiltersBtn').catch(() => {});
    await page.waitForTimeout(400);
  } else {
    insights.resultsAfterSearch = 'search input missing';
  }

  // Navigate to first strategy
  const firstStrategyLink = await page.$('.strategy-title-link');
  if (firstStrategyLink) {
    const [nav] = await Promise.all([
      page.waitForNavigation({ waitUntil: 'load', timeout: 8000 }).catch(() => null),
      firstStrategyLink.click()
    ]);
    insights.firstStrategyUrl = page.url();
    insights.firstStrategyTitle = await page.title();
    insights.firstStrategyNav = nav ? 'navigated' : 'no-nav';
    await page.goBack({ waitUntil: 'networkidle' }).catch(() => {});
  } else {
    insights.firstStrategyTitle = 'no strategy link found';
  }

  // Analyzer interaction
  const orderInput = await page.$('#anOrder');
  const leverageInput = await page.$('#anLev');
  const analyzeBtn = await page.$('#anAnalyzeBtn');
  if (orderInput && leverageInput && analyzeBtn) {
    await orderInput.fill('750');
    await leverageInput.fill('8');
    await analyzeBtn.click();
    await page.waitForTimeout(1200);
    insights.analyzerStatus = await page.textContent('#anStatus').catch(() => 'no status');
    insights.analyzerKpiSnippet = await page.textContent('#anKpiGrid').then(t => t.slice(0, 140).trim()).catch(() => 'no kpis');
  } else {
    insights.analyzerStatus = 'analyzer widgets missing';
  }

  // TradingView username check CTA
  const tvBtn = await page.$('#tvReqBtn');
  if (tvBtn) {
    await tvBtn.click();
    await page.waitForTimeout(600);
    const modals = ['#usernameStatusModal', '#usernameNotFoundModal', '#subscriptionModal'];
    const visibleModal = [];
    for (const selector of modals) {
      if (await page.$eval(selector, el => window.getComputedStyle(el).display !== 'none').catch(() => false)) {
        visibleModal.push(selector);
      }
    }
    insights.usernameModal = visibleModal.join(', ') || 'none opened';
  } else {
    insights.usernameModal = 'tv button missing';
  }

} catch (err) {
  insights.error = err.message;
} finally {
  await browser.close();
  console.log(JSON.stringify(insights, null, 2));
}
