import React, { useEffect, useId, useRef, useState } from "react";
import { __ } from "@wordpress/i18n";
import { toast } from "sonner";

import {
  activateNiroHelp,
  downloadNiroHelp,
  hideNiroHelpButton,
} from "../../api";

/** Where the install is: idle (button shown), installing, or activating. */
type Phase = "idle" | "installing" | "activating";

/**
 * How long the popover stays open after the pointer leaves it, in ms, so a
 * small slip off the edge does not close it.
 */
const CLOSE_DELAY = 200;

const errorMessage = (error: any) =>
  error?.message || __("Something went wrong. Please try again.", "image-sizes");

/**
 * "NiroHelp NEW" button in the admin header.
 *
 * Hovering it opens a popover promoting NiroHelp, which stays open while the
 * pointer is over the button or the popover; a click (or Enter/Space) opens it
 * too, for touch and keyboard. The copy comes from PHP (NiroHelp::promo_data()):
 * a migration message when a docs/helpdesk plugin NiroHelp imports from is
 * active, a store message on WooCommerce sites, a general one otherwise.
 * The "NEW" badge always shows. "Install free" downloads NiroHelp,
 * then activates it, as two requests so the button reads "Installing…" and then
 * "Activating…", then opens NiroHelp. "Hide this button" hides it for this user.
 *
 * Every page mounts its own Header, so what changes here is written back to
 * window.THUMBPRESS.nirohelp for the next page to read.
 */
const NiroHelpButton = () => {
  const promo = window.THUMBPRESS?.nirohelp;

  const [visible, setVisible] = useState<boolean>(!!promo?.show);
  const [open, setOpen] = useState<boolean>(false);
  const [phase, setPhase] = useState<Phase>("idle");
  // Becomes 'installed' once the download succeeds, so a failed activation retries only that step.
  const [status, setStatus] = useState(promo?.status ?? "not_installed");
  const [hiding, setHiding] = useState<boolean>(false);

  const wrapperRef = useRef<HTMLDivElement>(null);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const closeTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const popoverId = useId();
  const titleId = useId();

  // Close on Escape or on a click outside the button and popover.
  useEffect(() => {
    if (!open) {
      return;
    }

    const onPointerDown = (event: MouseEvent) => {
      if (wrapperRef.current && !wrapperRef.current.contains(event.target as Node)) {
        setOpen(false);
      }
    };

    const onKeyDown = (event: KeyboardEvent) => {
      if ("Escape" === event.key) {
        setOpen(false);
        triggerRef.current?.focus();
      }
    };

    document.addEventListener("mousedown", onPointerDown);
    document.addEventListener("keydown", onKeyDown);

    return () => {
      document.removeEventListener("mousedown", onPointerDown);
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [open]);

  const cancelClose = () => {
    if (closeTimer.current) {
      clearTimeout(closeTimer.current);
      closeTimer.current = null;
    }
  };

  // Clear a pending close if the button unmounts (a page change, or "Hide this button").
  useEffect(() => cancelClose, []);

  if (!visible || !promo?.show) {
    return null;
  }

  const installing = "idle" !== phase;

  const openPopover = () => {
    cancelClose();
    setOpen(true);
  };

  // Keep the popover up while NiroHelp installs, so the progress stays visible.
  const scheduleClose = () => {
    if (installing) {
      return;
    }

    cancelClose();
    closeTimer.current = setTimeout(() => setOpen(false), CLOSE_DELAY);
  };

  const handleInstall = async () => {
    try {
      if ("not_installed" === status) {
        setPhase("installing");
        await downloadNiroHelp();
        setStatus("installed");
        promo.status = "installed";
      }

      setPhase("activating");
      const response = await activateNiroHelp();

      // Stays on "Activating…" while the browser opens NiroHelp.
      toast.success(response.message);
      window.location.href = response.redirect_url;
    } catch (error) {
      toast.error(errorMessage(error));
      setPhase("idle");
    }
  };

  const handleHide = async () => {
    setHiding(true);

    try {
      await hideNiroHelpButton();
      promo.show = false;
      setOpen(false);
      setVisible(false);
    } catch (error) {
      toast.error(errorMessage(error));
      setHiding(false);
    }
  };

  let installLabel: string = __("Install Now", "image-sizes");
  if ("installing" === phase) {
    installLabel = __("Installing…", "image-sizes");
  } else if ("activating" === phase) {
    installLabel = __("Activating…", "image-sizes");
  } else if ("installed" === status) {
    installLabel = __("Activate free", "image-sizes");
  }

  return (
    <div
      ref={wrapperRef}
      className="relative"
      onMouseEnter={openPopover}
      onMouseLeave={scheduleClose}
    >
      <button
        ref={triggerRef}
        type="button"
        aria-expanded={open}
        aria-controls={popoverId}
        onClick={openPopover}
        className="flex items-center gap-2 h-10 px-3 rounded-lg border border-[#E4DEF5] bg-white text-sm font-medium text-thumbpress-title cursor-pointer hover:border-thumbpress-primary duration-300"
      >
        {promo.logo_url && (
          <img
            src={promo.logo_url}
            alt=""
            width={20}
            height={20}
            className="w-5 h-5 shrink-0 rounded"
          />
        )}
        NiroHelp
        <span className="rounded-full bg-[#F4253C] px-2 py-0.5 text-[11px] leading-4 font-semibold tracking-wide text-white uppercase">
          {__("New", "image-sizes")}
        </span>
      </button>

      {open && (
        /* The top padding is a transparent bridge over the gap below the
           button, so moving the pointer down does not leave the wrapper. */
        <div className="absolute top-full left-1/2 z-[9999] w-[380px] -translate-x-1/2 pt-3">
          <div
            id={popoverId}
            role="dialog"
            aria-labelledby={titleId}
            className="relative rounded-xl border border-[#F0EDFB] bg-white p-6 text-left shadow-[0_12px_40px_0_rgba(27,37,56,0.14)]"
          >
            <button
              type="button"
              aria-label={__("Close", "image-sizes")}
              onClick={() => setOpen(false)}
              className="absolute top-3 right-3 flex h-7 w-7 items-center justify-center rounded-full border-0 bg-transparent text-thumbpress-body cursor-pointer hover:bg-[#F0EDFB] duration-300"
            >
              <svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true">
                <path d="M1 1l10 10M11 1L1 11" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" />
              </svg>
            </button>

            <p className="m-0 mb-2 pr-8 text-xs font-semibold tracking-wide text-[#0E9F9A] uppercase">
              {__("NiroHelp · From the ThumbPress team", "image-sizes")}
            </p>

            <h3
              id={titleId}
              className="m-0 mb-3 pr-6 text-lg leading-6 font-bold text-thumbpress-title"
            >
              {promo.heading}
            </h3>

            <p className="m-0 mb-5 text-sm leading-relaxed text-thumbpress-body">
              {promo.message}
            </p>

            <div className="flex items-center gap-5">
              <button
                type="button"
                onClick={handleInstall}
                disabled={installing || hiding}
                aria-busy={installing}
                className="h-10 px-5 rounded-lg border-0 bg-thumbpress-primary text-sm font-semibold text-white cursor-pointer hover:bg-[#33137D] duration-300 disabled:cursor-not-allowed disabled:opacity-80"
              >
                {installLabel}
              </button>

              <a
                href={promo.learn_more_url}
                target="_blank"
                rel="noreferrer"
                className="text-sm font-medium text-thumbpress-primary hover:text-[#33137D] duration-300"
              >
                {__("Learn more", "image-sizes")}
                <span aria-hidden="true"> →</span>
              </a>
            </div>

            <div className="mt-5 flex items-center justify-between border-t border-[#F0EDFB] pt-4 text-xs text-[#6B7080]">
              <a
                href={promo.wporg_url}
                target="_blank"
                rel="noreferrer"
                className="text-[#6B7080] hover:text-thumbpress-title duration-300"
              >
                {__("Installs from WordPress.org", "image-sizes")}
              </a>
              <button
                type="button"
                onClick={handleHide}
                disabled={hiding || installing}
                className="border-0 bg-transparent p-0 text-xs text-[#6B7080] cursor-pointer hover:text-thumbpress-title duration-300 disabled:cursor-not-allowed disabled:opacity-50"
              >
                {__("Hide this button", "image-sizes")}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default NiroHelpButton;
