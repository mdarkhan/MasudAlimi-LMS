// Cloudflare Worker `masudalimi-uptime` (account masudalimiofficial, deployed from the dashboard 2026-12-10).
// Kept here as the record of what is deployed — edit it in Workers & Pages → masudalimi-uptime → Edit code,
// then update this copy. Called by .github/workflows/uptime.yml.
//
// Uptime probe for masudalimi.com: GitHub's runners are challenged by Bot Fight Mode, so GitHub asks this Worker,
// which checks the site from inside Cloudflare. 200 = /up and home page both 200; 503 otherwise.
const SITE = "https://masudalimi.com";
async function check(path) {
  try {
    const r = await fetch(SITE + path, { headers: { "User-Agent": "MasudAlimi-Uptime/1.0" }, redirect: "manual" });
    return { status: r.status, mitigated: r.headers.get("cf-mitigated") };
  } catch (e) {
    return { status: 0, error: String(e) };
  }
}
export default {
  async fetch() {
    const [up, home] = await Promise.all([check("/up"), check("/")]);
    const ok = up.status === 200 && home.status === 200;
    return Response.json({ ok, up, home, checked_at: new Date().toISOString() }, { status: ok ? 200 : 503, headers: { "Cache-Control": "no-store" } });
  },
};
