<style>
    .sale-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
    .sale-tile { background: #fff; border: 1px solid #eee; border-radius: 12px; padding: 12px 14px; min-width: 0; display: block; }
    .sale-tile h3 { font-weight: 600; color: #6b7280; font-size: .9rem; }
    .sale-tile b { display: block; font-size: 1.9rem; line-height: 1.1; color: #00204E; font-variant-numeric: tabular-nums; }
    .sale-tile b.out { color: #b91c1c; }
    .sale-tile span { color: #6b7280; font-size: .85rem; }
    .sale-tile small { display: block; color: #9a7b2c; font-size: .8rem; margin-top: 4px; }
    .sale-tile-money { background: #F6F1E6; border-color: #e8dcc0; }
    .sale-tile-money small { color: #374151; }
    .sale-tile.is-off { opacity: .55; }
    .sale-tile-empty { grid-column: span 2; border-style: dashed; }
</style>
