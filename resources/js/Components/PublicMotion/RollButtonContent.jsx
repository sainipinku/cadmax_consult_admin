/**
 * Shared dual-span vertical text roll helper used inside `.group` or `.sr-magnetic-btn` CTAs.
 */
export default function RollButtonContent({ children, className = '' }) {
    return (
        <span className={`sr-roll-wrap ${className}`}>
            <span>{children}</span>
            <span aria-hidden="true">{children}</span>
        </span>
    );
}
