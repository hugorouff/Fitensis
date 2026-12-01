<?php

namespace App\Controller;

use App\Service\GymStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class BodyCompositionController extends AbstractController
{
    #[Route('/suivi-corporel', methods:['GET', 'POST'])]
    public function index(Request $r, GymStore $store): Response
    {
        $uid = $store->user()['id'];
        $db = $store->db();
        if ($r->isMethod('POST')) {
            try {
                $date = $r->request->getString('date');
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if (!$d || $d->format('Y-m-d') !== $date || $date > date('Y-m-d')) throw new \InvalidArgumentException('Date invalide.');
                $values = [];
                foreach (['weight' => [1, 350], 'muscle_mass' => [0, 350], 'body_fat' => [0, 100], 'waist' => [20, 250]] as $field => [$min, $max]) {
                    $raw = $r->request->getString($field);
                    if ($raw === '' && $field !== 'weight') {
                        $values[$field] = null;
                        continue;
                    }
                    if (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw < $min || (float)$raw > $max) throw new \InvalidArgumentException('Mesure invalide.');
                    $values[$field] = (float)$raw;
                }
                if ($values['muscle_mass'] !== null && $values['muscle_mass'] > $values['weight']) throw new \InvalidArgumentException('La masse musculaire ne peut dépasser le poids.');
                $id = $r->request->getInt('id');
                $values += ['date' => $date, 'user_id' => $uid];
                if ($id) {
                    if (!$db->fetchOne('SELECT 1 FROM measurements WHERE id=? AND user_id=?', [$id, $uid])) throw new \InvalidArgumentException('Mesure introuvable.');
                    $db->update('measurements', $values, ['id' => $id, 'user_id' => $uid]);
                } else {
                    $db->insert('measurements', $values);
                }
                $this->addFlash('success', 'Mesures enregistrées.');
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
            return $this->redirect('/suivi-corporel');
        }
        $rows = $db->fetchAllAssociative('SELECT id,date,weight,muscle_mass,body_fat,waist FROM measurements WHERE user_id=? ORDER BY date,id', [$uid]);
        $period = $r->query->getString('period', 'all');
        if (!in_array($period, ['30', '90', '365', 'all'], true)) $period = 'all';
        if ($period !== 'all') {
            $from = (new \DateTimeImmutable('today'))->modify('-'.((int)$period-1).' days')->format('Y-m-d');
            $rows = array_values(array_filter($rows, fn($row) => $row['date'] >= $from));
        }
        $edit = $r->query->getInt('edit') ? $db->fetchAssociative('SELECT id,date,weight,muscle_mass,body_fat,waist FROM measurements WHERE id=? AND user_id=?', [$r->query->getInt('edit'), $uid]) : null;
        if ($r->query->getInt('edit') && !$edit) throw $this->createNotFoundException();
        $charts = self::charts($rows);
        return $this->render('coaching/body.html.twig', ['rows' => array_reverse($rows), 'charts' => $charts, 'today' => date('Y-m-d'), 'edit' => $edit?:null, 'period' => $period]);
    }
    public static function charts(array $rows): array
    {
        $charts = [];
        foreach (['weight' => ['Poids', 'kg'], 'muscle_mass' => ['Masse musculaire', 'kg'], 'body_fat' => ['Masse grasse', '%'], 'waist' => ['Tour de taille', 'cm']] as $key => [$label, $unit]) {
            $points = array_values(array_filter($rows, fn($row) => $row[$key] !== null));
            if (!$points) continue;
            $vals = array_map(fn($row) => (float)$row[$key], $points);
            $lo = min($vals);
            $hi = max($vals);
            $range = max(1, $hi-$lo);
            $first = strtotime($points[0]['date']);
            $last = strtotime($points[count($points)-1]['date']);
            $coords = [];
            $labels = [];
            foreach ($points as $p) {
                $coords[] = round($last === $first?200:12+376*(strtotime($p['date'])-$first)/max(1, $last-$first), 2).','.round($hi === $lo?60:108-96*((float)$p[$key]-$lo)/$range, 2);
                $labels[] = $p['date'].' : '.number_format((float)$p[$key], 1, ',', ' ').' '.$unit;
            }
            $charts[] = ['label' => $label, 'unit' => $unit, 'latest' => end($vals), 'delta' => end($vals)-$vals[0], 'points' => implode(' ', $coords), 'coords' => $coords, 'labels' => $labels, 'min' => $lo, 'max' => $hi, 'first' => $points[0]['date'], 'last' => $points[count($points)-1]['date']];
        }
        return $charts;
    }
    #[Route('/suivi-corporel/supprimer', methods:['POST'])]
    public function delete(Request $r, GymStore $store): Response
    {
        $store->db()->delete('measurements', ['user_id' => $store->user()['id'], 'id' => $r->request->getInt('id')]);
        return $this->redirect('/suivi-corporel');
    }
}
