# Subscription Test Plan (Phase 6)

Covered by `tests/Feature/SaaS/Phase6SubscriptionTest.php`:

1. Compatibility open without enforcement  
2. Plan + version creation; historical price preserved  
3. Trial activation, scheduler expiry, duplicate trial protection  
4. Feature entitlement denial  
5. Planned feature cannot be operational entitlement  
6. Vehicle quota + existing data preserved  
7. Sequential MySQL quota lock (not multi-process)  
8. Verified payment activation; amount mismatch; duplicate event  
9. Offline sync reject on expiry; pending ops preserved; retry after paid renewal  
10. Upgrade request + platform apply  
11. Cross-tenant isolation  
12. Driver cannot manage billing  

Regression: full suite includes accounting + sync tests.
