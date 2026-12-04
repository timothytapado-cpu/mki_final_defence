import { useEffect } from "react";
import { Link, useLocation } from "react-router-dom";
import { ButtonLink } from "../../components/ui";
import { PublicCatalog } from "./Products";

export default function Landing() {
  const { hash } = useLocation();
  useEffect(() => {
    if (hash === "#products") document.getElementById("products")?.scrollIntoView();
  }, [hash]);

  return (
    <div className="max-w-[1312px] mx-auto px-4 sm:px-8 py-10 sm:py-16 space-y-14">
      <section className="grid lg:grid-cols-[1fr_540px] gap-10 items-center">
        <div>
          <p className="text-[12px] text-brand tracking-wide">METRO KITCHEN  /  TOP TOKYO GROCERS</p>
          <h1 className="text-[38px] sm:text-[52px] font-bold leading-[1.15] mt-4">Great food.<br />Stronger partnerships.</h1>
          <p className="text-[16px] sm:text-[18px] text-muted mt-6 max-w-xl">Order for your home or your business from Metro Kitchen Innovations Inc. One login takes you to the right place.</p>
          <div className="flex flex-wrap gap-3 mt-8">
            <ButtonLink to="/login" variant="primary">Log in</ButtonLink>
            <ButtonLink to="/register/business">Register your business</ButtonLink>
          </div>
          <p className="text-[13px] text-muted mt-6">
            <a href="#products" className="text-brand">Browse products</a>
            {"  ·  "}
            Shopping for your home? <Link className="text-brand" to="/register/retail">Create a retail account</Link>
          </p>
        </div>
        <img src="/hero.png" alt="Chicken karaage in a stoneware bowl" className="rounded-2xl w-full h-[320px] sm:h-[460px] object-cover" />
      </section>
      <PublicCatalog />
      <footer className="text-[12px] text-muted">© 2026 Metro Kitchen Innovations Inc.  ·  Academic demonstration</footer>
    </div>
  );
}
