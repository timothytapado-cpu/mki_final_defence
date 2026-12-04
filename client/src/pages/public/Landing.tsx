import { ButtonLink } from "../../components/ui";

export default function Landing() {
  return (
    <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-10 sm:py-14 space-y-6">
      <section className="grid lg:grid-cols-[1fr_540px] gap-8 items-center">
        <div>
          <p className="text-[12px] text-brand tracking-wide">METRO KITCHEN  /  TOP TOKYO GROCERS</p>
          <h1 className="text-[38px] sm:text-[52px] font-bold leading-[1.15] mt-4">Great food.<br />Stronger partnerships.<br />One connected platform.</h1>
          <p className="text-[16px] sm:text-[18px] text-muted mt-6 max-w-xl">From your family table to your branch kitchen, discover a simpler way to order, replenish and grow with Metro Kitchen Innovations Inc.</p>
          <div className="flex flex-wrap gap-4 mt-6">
            <ButtonLink to="/login/retail" variant="primary">Shop retail</ButtonLink>
            <ButtonLink to="/login/business">Business partner login</ButtonLink>
          </div>
          <p className="text-[12px] text-muted mt-6">Separate retail and wholesale experiences. Built around your needs.</p>
        </div>
        <img src="/hero.png" alt="Chicken karaage in a stoneware bowl" className="rounded-2xl w-full h-[320px] sm:h-[460px] object-cover" />
      </section>

      <h2 className="text-[26px] sm:text-[30px] font-bold pt-4">The right experience for every customer.</h2>
      <section className="grid md:grid-cols-3 gap-6">
        {[
          ["For your home", "Explore Top Tokyo Grocers. Retail favorites, simple checkout and convenient payment options.", "Explore retail", "/login/retail"],
          ["For your business", "Partner-only wholesale catalog, bulk ordering and clear purchase order records.", "Become a partner", "/register/business"],
          ["For our teams", "Secure departmental workspaces for Finance, Purchasing, Marketing and governance.", "Internal staff login", "/login/staff"],
        ].map(([t, d, cta, to]) => (
          <div key={t} className="bg-white border border-line rounded-xl p-8">
            <h3 className="text-[22px] font-semibold">{t}</h3>
            <p className="text-muted mt-5 min-h-10">{d}</p>
            <ButtonLink to={to} className="mt-5">{cta}</ButtonLink>
          </div>
        ))}
      </section>
      <section className="bg-white border border-line rounded-xl p-8">
        <h3 className="text-[22px] font-semibold">Better kitchens start with dependable supply.</h3>
        <p className="text-muted mt-5">Metro Kitchen Innovations Inc. connects retail customers and approved business partners through one carefully governed ordering and distribution platform. Top Tokyo Grocers is the retail experience.</p>
      </section>
      <footer className="grid sm:grid-cols-3 gap-4 items-center text-[12px] text-muted pt-2">
        <p>Metro Kitchen Innovations Inc.<br />Ordering &amp; distribution platform</p>
        <p>Company  ·  Contact  ·  Privacy  ·  Terms<br />© 2026 MKI • Academic demonstration</p>
        <div className="sm:text-right"><ButtonLink to="/demo">Open academic demo</ButtonLink></div>
      </footer>
    </div>
  );
}
