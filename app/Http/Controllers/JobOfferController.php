<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobOfferRequest;
use App\Models\JobOffer;
use App\Models\Source;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * CRUD des offres d'emploi : consultation, recherche/filtres, saisie manuelle,
 * modification, suppression, activation, validation/rejet, accès à
 * l'annonce originale et détection des doublons.
 */
class JobOfferController extends Controller
{
    /**
     * Liste des offres avec recherche et filtres.
     */
    public function index(Request $request): View
    {
        $query = JobOffer::query()->with('source');

        // Recherche texte (intitulé, société, description, compétences).
        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($sub) use ($search) {
                $sub->where('title', 'like', '%'.$search.'%')
                    ->orWhere('company', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhere('skills', 'like', '%'.$search.'%');
            });
        }
        if ($sourceId = $request->query('source_id')) {
            $query->where('source_id', (int) $sourceId);
        }
        if ($city = trim((string) $request->query('city'))) {
            $query->where('location', 'like', '%'.$city.'%');
        }
        if ($contract = trim((string) $request->query('contract'))) {
            $query->where('contract_type', $contract);
        }
        if (in_array($request->query('moderation'), ['pending', 'validated', 'rejected'], true)) {
            $query->where('moderation_status', $request->query('moderation'));
        }
        if ($request->query('active') !== null && $request->query('active') !== '') {
            $query->where('is_active', $request->boolean('active'));
        }
        if (($salaryMin = $request->query('salary_min')) !== null && $salaryMin !== '') {
            // Offres dont la fourchette recouvre le salaire minimum recherché.
            $query->where(function ($sub) use ($salaryMin) {
                $sub->where('salary_max', '>=', (float) $salaryMin)
                    ->orWhere('salary_min', '>=', (float) $salaryMin);
            });
        }

        match ($request->query('sort', 'recent')) {
            'published' => $query->orderByDesc('published_at'),
            'salary' => $query->orderByDesc('salary_max'),
            'alpha' => $query->orderBy('title'),
            default => $query->orderByDesc('collected_at')->orderByDesc('id'),
        };

        return view('offers.index', [
            'offers' => $query->paginate(20)->withQueryString(),
            'sources' => Source::orderBy('name')->get(),
            'filters' => $request->only(['q', 'source_id', 'city', 'contract', 'moderation', 'active', 'salary_min', 'sort']),
        ]);
    }

    public function create(): View
    {
        return view('offers.form', [
            'offer' => new JobOffer(['is_active' => true, 'moderation_status' => JobOffer::MODERATION_PENDING]),
        ]);
    }

    /**
     * Enregistre une offre saisie manuellement, avec détection de doublons
     * (URL originale, puis société + intitulé + localisation en complément).
     */
    public function store(JobOfferRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // 1) Doublon par URL originale : bloqué sans exception.
        $url = trim((string) ($data['original_url'] ?? ''));
        $url = preg_replace('/#.*$/', '', $url) ?: null;
        if ($url !== null) {
            $duplicate = JobOffer::where('original_url', $url)->first();
            if ($duplicate !== null) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors([
                        'duplicate_url' => sprintf(
                            'Une offre avec la même URL originale existe déjà (n° %d). Modifiez l\'offre existante plutôt que de la recréer.',
                            $duplicate->id
                        ),
                    ]);
            }
        }

        // 2) Doublon par société + intitulé + localisation : forçable.
        if (! $request->boolean('force')) {
            $dedupKey = JobOffer::computeDedupKey($data['company'] ?? null, $data['title'] ?? null, $data['location'] ?? null);
            if ($dedupKey !== null && JobOffer::where('dedup_key', $dedupKey)->exists()) {
                return $this->rejectDuplicate(
                    'Une offre avec la même société, le même intitulé et la même localisation existe déjà.',
                    $request
                );
            }
        }

        $offer = JobOffer::create($this->payload($request) + [
            'source_id' => null,
            'source_site_name' => 'Saisie manuelle',
            'collected_at' => now(),
            'moderation_status' => JobOffer::MODERATION_PENDING,
            'manually_edited_at' => now(),
        ]);

        return redirect()->route('offers.show', $offer)
            ->with('success', 'Offre créée.');
    }

    public function show(JobOffer $offer): View
    {
        return view('offers.show', ['offer' => $offer]);
    }

    public function edit(JobOffer $offer): View
    {
        return view('offers.form', ['offer' => $offer]);
    }

    public function update(JobOfferRequest $request, JobOffer $offer): RedirectResponse
    {
        $offer->fill($this->payload($request));
        $offer->manually_edited_at = now();
        $offer->save();

        return redirect()->route('offers.show', $offer)
            ->with('success', 'Offre mise à jour.');
    }

    public function destroy(JobOffer $offer): RedirectResponse
    {
        $offer->delete();

        return redirect()->route('offers.index')
            ->with('success', 'Offre supprimée.');
    }

    /** Active ou désactive une offre. */
    public function toggle(JobOffer $offer): RedirectResponse
    {
        $offer->is_active = ! $offer->is_active;
        $offer->save();

        return redirect()->back()
            ->with('success', sprintf('Offre « %s » %s.', $offer->title, $offer->is_active ? 'activée' : 'désactivée'));
    }

    /** Marque une offre comme validée, rejetée ou à traiter. */
    public function moderate(Request $request, JobOffer $offer): RedirectResponse
    {
        $status = (string) $request->input('status');
        if (! in_array($status, [JobOffer::MODERATION_PENDING, JobOffer::MODERATION_VALIDATED, JobOffer::MODERATION_REJECTED], true)) {
            return redirect()->back()->with('error', 'Statut de modération inconnu.');
        }

        $offer->moderation_status = $status;
        $offer->save();

        $labels = [
            JobOffer::MODERATION_VALIDATED => 'validée',
            JobOffer::MODERATION_REJECTED => 'rejetée',
            JobOffer::MODERATION_PENDING => 'remise à traiter',
        ];

        return redirect()->back()
            ->with('success', sprintf('Offre « %s » %s.', $offer->title, $labels[$status]));
    }

    /**
     * Construit les attributs enregistrables communs (store/update).
     *
     * @return array<string, mixed>
     */
    private function payload(JobOfferRequest $request): array
    {
        $data = $request->validated();
        $url = trim((string) ($data['original_url'] ?? ''));
        $url = preg_replace('/#.*$/', '', $url) ?: null;

        $dedupKey = JobOffer::computeDedupKey(
            $data['company'] ?? null,
            $data['title'] ?? null,
            $data['location'] ?? null
        );

        return [
            'title' => $data['title'],
            'company' => $data['company'] ?? null,
            'location' => $data['location'] ?? null,
            'contract_type' => $data['contract_type'] ?? null,
            'experience' => $data['experience'] ?? null,
            'education_level' => $data['education_level'] ?? null,
            'skills' => $data['skills'] ?? null,
            'description' => $data['description'] ?? null,
            'salary_min' => ($data['salary_min'] ?? null) !== null && $data['salary_min'] !== '' ? $data['salary_min'] : null,
            'salary_max' => ($data['salary_max'] ?? null) !== null && $data['salary_max'] !== '' ? $data['salary_max'] : null,
            'salary_currency' => $data['salary_currency'] ?? null,
            'salary_periodicity' => $data['salary_periodicity'] ?? null,
            'published_at' => $data['published_at'] ?? null,
            'application_deadline' => $data['application_deadline'] ?? null,
            'original_url' => $url,
            'dedup_key' => $dedupKey,
            // Le formulaire envoie toujours la valeur (0 via le champ caché
            // quand la case est décochée) : pas de défaut « true » qui
            // réactiverait silencieusement une offre désactivée.
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * Redirige vers le formulaire en signalant un doublon détecté.
     */
    private function rejectDuplicate(string $message, JobOfferRequest $request): RedirectResponse
    {
        return redirect()->back()
            ->withInput()
            ->withErrors(['duplicate' => $message.' Cochez « Forcer l\'enregistrement » pour la conserver tout de même.']);
    }
}
